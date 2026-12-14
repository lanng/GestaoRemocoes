<?php

namespace Tests\Feature\Services\Cte;

use App\Enums\CteDocumentStatusEnum;
use App\Enums\FiscalDocumentStatusEnum;
use App\Enums\FiscalDocumentWorkflowOriginEnum;
use App\Filament\Resources\CteEmissionResource\Pages\ViewCteEmission;
use App\Models\CteDocument;
use App\Models\CteDocumentNfe;
use App\Models\MdfeDocument;
use App\Models\User;
use App\Services\Cte\BuildCteXml;
use App\Services\Cte\EditRejectedCteDocument;
use App\Services\Cte\ReconcileCteDocumentWithSefaz;
use App\Services\Dfe\AccessKey;
use App\Services\Dfe\SefazCertificate;
use App\Services\Dfe\SefazResponse;
use App\Services\Dfe\SefazSoapClient;
use App\Services\Dfe\XmlSigner;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\DfeTestCertificate;
use Tests\TestCase;

class ReconcileCteDocumentWithSefazTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-14 14:00:00', 'America/Sao_Paulo'));

        config([
            'dfe.tp_amb' => '2',
            'dfe.emit.cnpj' => '12563112000130',
            'dfe.cte.serie' => '1',
            'dfe.cte.production_enabled' => false,
            'dfe.numbering_start' => null,
        ]);

        Storage::fake('dfe');
    }

    public function test_reconciles_not_found_217_and_unlocks_retry_and_supersede(): void
    {
        $document = $this->createReconciliationRequiredCte(number: 900003302);
        $notFoundXml = $this->consultXml(
            accessKey: (string) $document->access_key,
            cStat: '217',
            xMotivo: 'Rejeição: CT-e não consta na base de dados da SEFAZ',
        );

        $client = $this->createMock(SefazSoapClient::class);
        $client->expects($this->once())
            ->method('consult')
            ->with($document->access_key)
            ->willReturn(SefazResponse::fromSoapXml($notFoundXml));

        $this->app->instance(SefazSoapClient::class, $client);

        $result = app(ReconcileCteDocumentWithSefaz::class)->handle($document);

        $this->assertSame('not_found', $result['outcome']);
        $updated = $result['document'];

        $this->assertSame(CteDocumentStatusEnum::REJECTED, $updated->status);
        $this->assertSame(FiscalDocumentStatusEnum::NOT_AUTHORIZED, $updated->fiscal_status);
        $this->assertSame('217', $updated->fiscal_status_code);
        $this->assertNull($updated->error_message);
        $this->assertNotEmpty($updated->response_xml);

        $editor = app(EditRejectedCteDocument::class);
        $this->assertTrue($editor->canRetry($updated));
        $this->assertTrue($editor->canEdit($updated));
        $this->assertTrue($editor->canSupersede($updated));
    }

    public function test_reconciles_authorized_100_and_archives_cte_proc(): void
    {
        $certificate = DfeTestCertificate::create();
        config(['dfe.cert_path' => $certificate['path'], 'dfe.cert_password' => $certificate['password']]);

        $document = $this->createReconciliationRequiredCte(number: 900003303, withRealSignedXml: true);
        preg_match('/<DigestValue>([^<]+)<\/DigestValue>/', (string) $document->payload_xml, $digestMatch);
        $digest = $digestMatch[1];

        $authorizedXml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<retConsSitCTe xmlns="http://www.portalfiscal.inf.br/cte" versao="4.00">'
            .'<tpAmb>2</tpAmb><verAplic>SP-CTe-2026-12-14-1</verAplic>'
            .'<cStat>100</cStat><xMotivo>Autorizado o uso do CT-e</xMotivo><cUF>35</cUF>'
            .'<protCTe versao="4.00"><infProt><tpAmb>2</tpAmb><verAplic>SP-CTe-2026-12-14-1</verAplic>'
            .'<chCTe>'.$document->access_key.'</chCTe><dhRecbto>2026-12-14T14:01:00-03:00</dhRecbto>'
            .'<nProt>135260000088888</nProt><digVal>'.$digest.'</digVal>'
            .'<cStat>100</cStat><xMotivo>Autorizado o uso do CT-e</xMotivo></infProt></protCTe>'
            .'</retConsSitCTe>';

        $client = $this->createMock(SefazSoapClient::class);
        $client->expects($this->once())
            ->method('consult')
            ->with($document->access_key)
            ->willReturn(SefazResponse::fromSoapXml($authorizedXml));

        $this->app->instance(SefazSoapClient::class, $client);

        $result = app(ReconcileCteDocumentWithSefaz::class)->handle($document);

        $this->assertSame('authorized', $result['outcome']);
        $authorized = $result['document'];

        $this->assertSame(CteDocumentStatusEnum::AUTHORIZED, $authorized->status);
        $this->assertSame(FiscalDocumentStatusEnum::AUTHORIZED, $authorized->fiscal_status);
        $this->assertSame('135260000088888', $authorized->protocol);
        $this->assertNotEmpty($authorized->xml_path);
        $this->assertTrue(Storage::disk('dfe')->exists((string) $authorized->xml_path));
    }

    public function test_marks_rejected_cte_as_superseded_with_reason_and_blocks_further_retry(): void
    {
        $document = $this->createReconciliationRequiredCte(number: 900003304);
        $document->forceFill([
            'status' => CteDocumentStatusEnum::REJECTED,
            'fiscal_status' => FiscalDocumentStatusEnum::NOT_AUTHORIZED,
            'fiscal_status_code' => '217',
            'fiscal_status_message' => 'CT-e não consta na base de dados da SEFAZ',
            'response_xml' => $this->consultXml((string) $document->access_key, '217', 'CT-e não consta na base de dados da SEFAZ'),
        ])->save();

        $editor = app(EditRejectedCteDocument::class);
        $superseded = $editor->supersede($document, 'Substituído pelo CT-e 3305 após queda da SEFAZ.');

        $this->assertSame(CteDocumentStatusEnum::SUPERSEDED, $superseded->status);
        $this->assertSame('Substituído pelo CT-e 3305 após queda da SEFAZ.', $superseded->replacement_reason);
        $this->assertFalse($editor->canRetry($superseded));
        $this->assertFalse($editor->canEdit($superseded));
        $this->assertFalse($editor->canSupersede($superseded));
    }

    public function test_blocks_superseding_when_document_has_linked_mdfe(): void
    {
        $document = $this->createReconciliationRequiredCte(number: 900003305);
        $document->forceFill([
            'status' => CteDocumentStatusEnum::REJECTED,
            'fiscal_status' => FiscalDocumentStatusEnum::NOT_AUTHORIZED,
            'fiscal_status_code' => '217',
            'response_xml' => $this->consultXml((string) $document->access_key, '217', 'CT-e não consta na base de dados da SEFAZ'),
        ])->save();

        $mdfe = MdfeDocument::factory()->create();
        $document->mdfeDocuments()->attach($mdfe->id, ['position' => 1]);

        $editor = app(EditRejectedCteDocument::class);
        $this->assertFalse($editor->canSupersede($document));

        $this->expectException(DomainException::class);
        $editor->supersede($document, 'Tentativa de substituição com MDF-e vinculado.');
    }

    public function test_view_cte_emission_consults_sefaz_and_marks_as_superseded(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        $document = $this->createReconciliationRequiredCte(number: 900003306);
        $notFoundXml = $this->consultXml(
            accessKey: (string) $document->access_key,
            cStat: '217',
            xMotivo: 'Rejeição: CT-e não consta na base de dados da SEFAZ',
        );

        $client = $this->createMock(SefazSoapClient::class);
        $client->expects($this->once())
            ->method('consult')
            ->with($document->access_key)
            ->willReturn(SefazResponse::fromSoapXml($notFoundXml));

        $this->app->instance(SefazSoapClient::class, $client);

        Livewire::test(ViewCteEmission::class, ['record' => $document->getKey()])
            ->assertActionVisible('consultSefazReconciliation')
            ->assertActionHidden('supersedeRejectedCte')
            ->callAction('consultSefazReconciliation')
            ->assertNotified('CT-e não consta na SEFAZ (cStat 217).')
            ->assertActionHidden('consultSefazReconciliation')
            ->assertActionVisible('retryRejectedCte')
            ->assertActionVisible('supersedeRejectedCte')
            ->callAction('supersedeRejectedCte', data: [
                'reason' => 'Substituído pelo CT-e 3307 após queda de conexão.',
            ])
            ->assertNotified('CT-e marcado como substituído.')
            ->assertActionHidden('supersedeRejectedCte')
            ->assertActionHidden('retryRejectedCte');

        $document->refresh();
        $this->assertSame(CteDocumentStatusEnum::SUPERSEDED, $document->status);
        $this->assertSame('Substituído pelo CT-e 3307 após queda de conexão.', $document->replacement_reason);
    }

    private function consultXml(string $accessKey, string $cStat, string $xMotivo): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<retConsSitCTe xmlns="http://www.portalfiscal.inf.br/cte" versao="4.00">'
            .'<tpAmb>2</tpAmb><verAplic>SP-CTe-2026-12-14-1</verAplic>'
            .'<cStat>'.$cStat.'</cStat><xMotivo>'.$xMotivo.'</xMotivo><cUF>35</cUF>'
            .'<chCTe>'.$accessKey.'</chCTe>'
            .'</retConsSitCTe>';
    }

    private function createReconciliationRequiredCte(int $number, bool $withRealSignedXml = false): CteDocument
    {
        $nfeAccessKey = '35261261149589026498550140000258291414476317';
        $nfeXmlPath = 'nfe-originals/2026/12/'.$nfeAccessKey.'.xml';
        $nfeXml = '<nfeProc><NFe><infNFe Id="NFe'.$nfeAccessKey.'"/></NFe></nfeProc>';
        Storage::disk('dfe')->put($nfeXmlPath, $nfeXml);

        $snapshot = [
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
        ];

        if ($withRealSignedXml) {
            $built = app(BuildCteXml::class)->handle($snapshot, $number, 1, '73105653');
            $accessKey = $built->accessKey;
            $payloadXml = (new XmlSigner(app(SefazCertificate::class)))->sign(
                $built->xml,
                'infCte',
                'http://www.portalfiscal.inf.br/cte',
                'CTe'.$built->accessKey,
            );
        } else {
            $accessKey = app(AccessKey::class)->build(
                cnpj: '12563112000130',
                aamm: '2612',
                serie: 1,
                number: $number,
                modelo: AccessKey::MODELO_CTE,
                tpEmis: '1',
                cct: '73105653',
            );
            $payloadXml = '<CTe/>';
        }

        $document = CteDocument::factory()->create([
            'cte_emission_batch_id' => null,
            'register_id' => null,
            'status' => CteDocumentStatusEnum::RECONCILIATION_REQUIRED,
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
            'payload_xml' => $payloadXml,
            'response_xml' => null,
            'error_stage' => 'transmission',
            'error_code' => 'transmission_outcome_unknown',
            'error_message' => 'Falha de conexão com a SEFAZ: cURL error 35: Recv failure: Connection reset by peer',
            'snapshot' => $snapshot,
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
