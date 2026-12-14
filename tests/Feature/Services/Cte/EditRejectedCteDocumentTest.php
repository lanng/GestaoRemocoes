<?php

namespace Tests\Feature\Services\Cte;

use App\Enums\CteDocumentStatusEnum;
use App\Enums\FiscalDocumentStatusEnum;
use App\Enums\FiscalDocumentWorkflowOriginEnum;
use App\Filament\Resources\CteEmissionResource\Pages\ViewCteEmission;
use App\Jobs\EmitCteDirectJob;
use App\Models\CteDocument;
use App\Models\CteDocumentNfe;
use App\Models\CteNumberSequence;
use App\Models\User;
use App\Services\Cte\EditRejectedCteDocument;
use App\Services\Cte\EmitCteDocument;
use App\Services\Dfe\AccessKey;
use App\Services\Dfe\SefazResponse;
use App\Services\Dfe\SefazSoapClient;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\DfeTestCertificate;
use Tests\TestCase;

class EditRejectedCteDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-14 12:00:00', 'America/Sao_Paulo'));

        config([
            'dfe.tp_amb' => '2',
            'dfe.emit.cnpj' => '12563112000130',
            'dfe.cte.serie' => '1',
            'dfe.cte.production_enabled' => false,
            'dfe.numbering_start' => null,
        ]);

        Storage::fake('dfe');
    }

    public function test_edits_and_enqueues_rejected_alcohol_cte_reusing_same_number_and_series(): void
    {
        Queue::fake();

        $certificate = DfeTestCertificate::create();
        config(['dfe.cert_path' => $certificate['path'], 'dfe.cert_password' => $certificate['password']]);

        CteNumberSequence::query()->create([
            'cnpj' => '12563112000130',
            'serie' => 1,
            'tp_amb' => '2',
            'next_number' => 900000010,
        ]);

        $document = $this->createRejectedAlcoholCte(number: 900000009, cStat: '531');
        $originalKey = (string) $document->access_key;

        $service = app(EditRejectedCteDocument::class);

        $this->assertTrue($service->canRetry($document));
        $this->assertTrue($service->canEdit($document));

        $updated = $service->save($document, [
            'freight_value' => '3600.50',
            'delivery_date' => '2026-12-16',
        ]);

        $this->assertSame('3600.50', data_get($updated->snapshot, 'value'));
        $this->assertSame('2026-12-16', data_get($updated->snapshot, 'dprev'));
        $this->assertSame('531', data_get($updated->snapshot, 'last_rejected_attempt.code'));
        $this->assertSame('900000009', $updated->cte_number);

        $queued = $service->enqueue($updated);

        $this->assertSame(CteDocumentStatusEnum::QUEUED, $queued->status);
        $this->assertSame('900000009', $queued->cte_number);
        $this->assertSame('1', $queued->series);
        $this->assertSame($originalKey, $queued->access_key);
        $this->assertNull($queued->payload_xml);
        $this->assertNull($queued->response_xml);

        Queue::assertPushed(EmitCteDirectJob::class, fn (EmitCteDirectJob $job): bool => $job->cteDocumentId === $queued->id);

        $transmittedXml = null;
        $client = $this->createMock(SefazSoapClient::class);
        $client->expects($this->never())->method('consult');
        $client->expects($this->once())
            ->method('transmit')
            ->willReturnCallback(function (string $signedXml) use (&$transmittedXml): SefazResponse {
                $transmittedXml = $signedXml;
                preg_match('/<DigestValue>([^<]+)<\/DigestValue>/', $signedXml, $digestMatch);
                preg_match('/Id="CTe(\d{44})"/', $signedXml, $keyMatch);
                $accessKey = $keyMatch[1];
                $digest = $digestMatch[1];
                $rawXml = '<?xml version="1.0" encoding="UTF-8"?>'
                    .'<retCTe xmlns="http://www.portalfiscal.inf.br/cte" versao="4.00">'
                    .'<tpAmb>2</tpAmb><cUF>35</cUF><verAplic>SP-CTe-2026-12-14-1</verAplic>'
                    .'<cStat>100</cStat><xMotivo>Autorizado o uso do CT-e</xMotivo>'
                    .'<protCTe versao="4.00"><infProt><tpAmb>2</tpAmb><verAplic>SP-CTe-2026-12-14-1</verAplic>'
                    .'<chCTe>'.$accessKey.'</chCTe><dhRecbto>2026-12-14T12:05:00-03:00</dhRecbto>'
                    .'<nProt>135260000099999</nProt><digVal>'.$digest.'</digVal>'
                    .'<cStat>100</cStat><xMotivo>Autorizado o uso do CT-e</xMotivo></infProt></protCTe></retCTe>';

                return SefazResponse::fromSoapXml($rawXml);
            });

        $this->app->instance(SefazSoapClient::class, $client);

        $authorized = app(EmitCteDocument::class)->attempt($queued);

        $this->assertSame(CteDocumentStatusEnum::AUTHORIZED, $authorized->status);
        $this->assertSame('900000009', $authorized->cte_number);
        $this->assertSame('1', $authorized->series);
        $this->assertSame($originalKey, $authorized->access_key);
        $this->assertStringContainsString('<nCT>900000009</nCT>', (string) $transmittedXml);
        $this->assertStringContainsString('<vTPrest>3600.50</vTPrest><vRec>3600.50</vRec>', (string) $transmittedXml);
        $this->assertStringContainsString('<vTotDFe>3600.50</vTotDFe>', (string) $transmittedXml);
        $this->assertSame(900000010, CteNumberSequence::query()->first()->next_number);
    }

    public function test_blocks_editing_or_retrying_duplicate_rejection_codes_204_and_539(): void
    {
        $service = app(EditRejectedCteDocument::class);

        foreach (['204' => 900000011, '539' => 900000012] as $duplicateCode => $number) {
            $document = $this->createRejectedAlcoholCte(number: $number, cStat: (string) $duplicateCode);

            $this->assertFalse($service->canRetry($document));
            $this->assertFalse($service->canEdit($document));

            try {
                $service->enqueue($document);
                $this->fail("Expected DomainException for cStat {$duplicateCode}.");
            } catch (DomainException $exception) {
                $this->assertStringContainsString('rejeição confirmada', $exception->getMessage());
            }
        }
    }

    public function test_blocks_retrying_when_response_environment_diverges(): void
    {
        $document = $this->createRejectedAlcoholCte(number: 900000012, cStat: '531', responseTpAmb: '1');
        $service = app(EditRejectedCteDocument::class);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('não correspondem ao ambiente atual');

        $service->enqueue($document);
    }

    public function test_view_cte_emission_exposes_edit_and_retry_actions_for_rejected_alcohol_cte(): void
    {
        Queue::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        $document = $this->createRejectedAlcoholCte(number: 900000015, cStat: '531');

        Livewire::test(ViewCteEmission::class, ['record' => $document->getKey()])
            ->assertActionVisible('editRejectedCte')
            ->assertActionVisible('retryRejectedCte')
            ->callAction('editRejectedCte', data: [
                'freight_value' => '3.556,80',
                'delivery_date' => '2026-12-16',
            ])
            ->assertNotified('CT-e rejeitado atualizado.')
            ->callAction('retryRejectedCte')
            ->assertNotified('CT-e reenfileirado com o mesmo número.');

        $document->refresh();

        $this->assertSame(CteDocumentStatusEnum::QUEUED, $document->status);
        $this->assertSame('900000015', $document->cte_number);
        $this->assertSame('3556.80', data_get($document->snapshot, 'value'));
        $this->assertSame('2026-12-16', data_get($document->snapshot, 'dprev'));
        Queue::assertPushed(EmitCteDirectJob::class, fn (EmitCteDirectJob $job): bool => $job->cteDocumentId === $document->id);
    }

    private function createRejectedAlcoholCte(int $number, string $cStat, string $responseTpAmb = '2'): CteDocument
    {
        $cct = '73105653';
        $accessKey = app(AccessKey::class)->build(
            cnpj: '12563112000130',
            aamm: '2612',
            serie: 1,
            number: $number,
            modelo: AccessKey::MODELO_CTE,
            tpEmis: '1',
            cct: $cct,
        );

        $nfeAccessKey = '35261261149589026498550140000258291414476317';
        $nfeXmlPath = 'nfe-originals/2026/12/'.$nfeAccessKey.'.xml';
        $nfeXml = '<nfeProc><NFe><infNFe Id="NFe'.$nfeAccessKey.'"/></NFe></nfeProc>';
        Storage::disk('dfe')->put($nfeXmlPath, $nfeXml);

        $responseXml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<retCTe xmlns="http://www.portalfiscal.inf.br/cte" versao="4.00">'
            .'<tpAmb>'.$responseTpAmb.'</tpAmb><cUF>35</cUF><verAplic>SP-CTe-2026-12-14-1</verAplic>'
            .'<cStat>'.$cStat.'</cStat><xMotivo>Rejeição: Valor a receber deve ser menor ou igual Valor da Prestação.</xMotivo>'
            .'<protCTe versao="4.00"><infProt><tpAmb>'.$responseTpAmb.'</tpAmb><verAplic>SP-CTe-2026-12-14-1</verAplic>'
            .'<chCTe>'.$accessKey.'</chCTe><dhRecbto>2026-12-14T11:54:26-03:00</dhRecbto>'
            .'<digVal>fAcm7wvMF6iPNVQFUlLDGbWb720=</digVal>'
            .'<cStat>'.$cStat.'</cStat><xMotivo>Rejeição: Valor a receber deve ser menor ou igual Valor da Prestação.</xMotivo>'
            .'</infProt></protCTe></retCTe>';

        $document = CteDocument::factory()->create([
            'cte_emission_batch_id' => null,
            'register_id' => null,
            'status' => CteDocumentStatusEnum::REJECTED,
            'fiscal_status' => FiscalDocumentStatusEnum::NOT_AUTHORIZED,
            'workflow_origin' => FiscalDocumentWorkflowOriginEnum::ControlledV1,
            'emitter' => 'direct',
            'execution_mode' => 'live',
            'cte_number' => (string) $number,
            'series' => '1',
            'access_key' => $accessKey,
            'protocol' => null,
            'authorized_at' => null,
            'issued_at' => null,
            'xml_path' => null,
            'fiscal_status_code' => $cStat,
            'fiscal_status_message' => 'Rejeição: Valor a receber deve ser menor ou igual Valor da Prestação.',
            'payload_xml' => '<CTe/>',
            'response_xml' => $responseXml,
            'snapshot' => [
                'schema_version' => 3,
                'line' => 'tank_alcohol',
                'modal' => '01',
                'value' => '3556.80',
                'dprev' => '2026-12-15',
                'origin' => ['ibge' => '3552551', 'name' => 'SUZANAPOLIS', 'uf' => 'SP'],
                'destination' => ['ibge' => '3506003', 'name' => 'BAURU', 'uf' => 'SP'],
                'rem' => [
                    'cnpj' => '61149589026498',
                    'ie' => '762014465113',
                    'xNome' => 'COOPERATIVA TESTE',
                    'xLgr' => 'ROD SP 595',
                    'nro' => 'S/N',
                    'xBairro' => 'ZONA RURAL',
                    'cMun' => '3552551',
                    'xMun' => 'SUZANAPOLIS',
                    'cep' => '15380000',
                    'uf' => 'SP',
                ],
                'dest' => [
                    'cnpj' => '48580847000208',
                    'ie' => '399116523112',
                    'xNome' => 'AVANT COMBUSTIVEIS LTDA',
                    'xLgr' => 'R BRASIL ALTO FURQUINI',
                    'nro' => '401',
                    'xBairro' => 'DISTRITO INDUSTRIAL',
                    'cMun' => '3525102',
                    'xMun' => 'JARDINOPOLIS',
                    'cep' => '14690000',
                    'uf' => 'SP',
                ],
                'delivery_party' => [
                    'cnpj' => '48580847000208',
                    'ie' => '399116523112',
                    'xNome' => 'BASE BAURU',
                    'xLgr' => 'AV TESTE',
                    'nro' => '100',
                    'xBairro' => 'CENTRO',
                    'cMun' => '3506003',
                    'xMun' => 'BAURU',
                    'cep' => '17010000',
                    'uf' => 'SP',
                ],
                'delivery_missing_fields' => [],
                'cargo_value' => '66786.66',
                'cargo_liters' => '19818.0000',
                'cargo_weight_kg' => 16000,
                'nfe_documents' => [
                    [
                        'access_key' => $nfeAccessKey,
                        'number' => '25829',
                        'series' => '14',
                        'cargo_value' => '66786.66',
                        'liters' => '19818.0000',
                        'net_weight_kg' => 16000,
                        'issued_at' => '2026-12-14T08:00:00-03:00',
                        'source_filename' => 'nfe.xml',
                    ],
                ],
            ],
        ]);

        CteDocumentNfe::query()->create([
            'cte_document_id' => $document->id,
            'access_key' => $nfeAccessKey,
            'number' => '25829',
            'series' => '14',
            'source_filename' => 'nfe.xml',
            'xml_path' => $nfeXmlPath,
            'sha256' => hash('sha256', $nfeXml),
            'extracted_data' => [
                'access_key' => $nfeAccessKey,
                'cargo_value' => '66786.66',
                'cargo_liters' => '19818.0000',
                'net_weight_kg' => 16000,
            ],
        ]);

        return $document->fresh(['nfeDocuments']);
    }
}
