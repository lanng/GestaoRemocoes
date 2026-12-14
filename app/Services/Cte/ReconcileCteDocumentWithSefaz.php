<?php

namespace App\Services\Cte;

use App\Enums\CteDocumentStatusEnum;
use App\Enums\FiscalDocumentStatusEnum;
use App\Models\CteDocument;
use App\Services\Dfe\SefazException;
use App\Services\Dfe\SefazResponse;
use App\Services\Dfe\SefazSoapClient;
use DomainException;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;

class ReconcileCteDocumentWithSefaz
{
    public function __construct(
        private SefazSoapClient $client,
        private RecordDirectCteResult $recorder,
        private CteBatchStatusUpdater $batchStatusUpdater,
    ) {}

    public function canConsult(CteDocument $document): bool
    {
        return $document->status === CteDocumentStatusEnum::RECONCILIATION_REQUIRED
            && $document->emitter === 'direct'
            && $document->execution_mode === 'live'
            && filled($document->access_key)
            && preg_match('/^\d{44}$/', (string) $document->access_key) === 1;
    }

    /**
     * Consulta a chave do CT-e na SEFAZ (CTeConsultaV4) e reconcilia o status local:
     * - cStat 100 (Autorizado): recupera protocolo, arquiva cteProc/DACTE e marca AUTHORIZED.
     * - cStat 217 (Não consta na base da SEFAZ): registra evidência fiscal e libera como REJECTED.
     * - Outros cStat: preserva RECONCILIATION_REQUIRED com o retorno mais recente para análise.
     *
     * @return array{outcome: 'authorized'|'not_found'|'inconclusive', document: CteDocument, response: SefazResponse}
     */
    public function handle(CteDocument $document): array
    {
        $document = CteDocument::query()->findOrFail($document->id);

        if (! $this->canConsult($document)) {
            throw new DomainException('Somente CT-es em reconciliação do emissor direto com chave de acesso válida podem ser consultados na SEFAZ.');
        }

        if ((string) config('dfe.tp_amb') === '1' && ! config('dfe.cte.production_enabled', false)) {
            throw new DomainException('A comunicação de CT-e em produção está bloqueada por DFE_CTE_PRODUCTION_ENABLED.');
        }

        try {
            $consult = $this->client->consult((string) $document->access_key);
        } catch (SefazException $exception) {
            throw new DomainException('Não foi possível consultar o CT-e na SEFAZ: '.$exception->getMessage(), previous: $exception);
        }

        if ($consult->isAuthorized()) {
            return $this->reconcileAuthorized($document, $consult);
        }

        if ($consult->cStat === '217' && blank($consult->protocol)) {
            return $this->reconcileNotFound($document, $consult);
        }

        return $this->recordInconclusive($document, $consult);
    }

    /**
     * @return array{outcome: 'authorized'|'inconclusive', document: CteDocument, response: SefazResponse}
     */
    private function reconcileAuthorized(CteDocument $document, SefazResponse $consult): array
    {
        if (blank($document->payload_xml) || blank($document->cte_number) || blank($document->series)) {
            throw new DomainException('A SEFAZ confirmou a autorização, mas o XML assinado original não está disponível para arquivamento automático.');
        }

        $built = new BuiltCte(
            xml: (string) $document->payload_xml,
            accessKey: (string) $document->access_key,
            number: (int) $document->cte_number,
            serie: (int) $document->series,
            cct: substr((string) $document->access_key, 35, 8),
        );

        DB::transaction(function () use ($document): void {
            $locked = CteDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($locked->status === CteDocumentStatusEnum::RECONCILIATION_REQUIRED) {
                $locked->forceFill([
                    'status' => CteDocumentStatusEnum::AUTHORIZING,
                ])->save();
            }
        });

        $recorded = $this->recorder->handle(
            $document->refresh(),
            $built,
            (string) $document->payload_xml,
            $consult,
        );

        return [
            'outcome' => $recorded->status === CteDocumentStatusEnum::AUTHORIZED ? 'authorized' : 'inconclusive',
            'document' => $recorded,
            'response' => $consult,
        ];
    }

    /**
     * @return array{outcome: 'not_found', document: CteDocument, response: SefazResponse}
     */
    private function reconcileNotFound(CteDocument $document, SefazResponse $consult): array
    {
        if ($document->fiscal_status === FiscalDocumentStatusEnum::AUTHORIZED) {
            throw new DomainException('O documento já possui autorização registrada localmente e divergiu da consulta (cStat 217); reconciliação manual necessária.');
        }

        $this->assertResponseMatchesEnvironment($consult);

        $updated = DB::transaction(function () use ($document, $consult): CteDocument {
            $locked = CteDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($locked->status !== CteDocumentStatusEnum::RECONCILIATION_REQUIRED) {
                throw new DomainException('O documento não está mais aguardando reconciliação.');
            }

            $locked->forceFill([
                'status' => CteDocumentStatusEnum::REJECTED,
                'fiscal_status' => FiscalDocumentStatusEnum::NOT_AUTHORIZED,
                'fiscal_status_code' => '217',
                'fiscal_status_message' => $consult->xMotivo ?? 'CT-e não consta na base de dados da SEFAZ.',
                'response_xml' => $consult->rawXml,
                'error_stage' => 'transmission',
                'error_code' => '217',
                'error_message' => null,
            ])->save();

            return $locked->refresh();
        });

        if ($updated->batch !== null) {
            $this->batchStatusUpdater->handle($updated->batch);
        }

        return [
            'outcome' => 'not_found',
            'document' => $updated,
            'response' => $consult,
        ];
    }

    /**
     * @return array{outcome: 'inconclusive', document: CteDocument, response: SefazResponse}
     */
    private function recordInconclusive(CteDocument $document, SefazResponse $consult): array
    {
        $updated = DB::transaction(function () use ($document, $consult): CteDocument {
            $locked = CteDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($locked->status === CteDocumentStatusEnum::RECONCILIATION_REQUIRED) {
                $locked->forceFill([
                    'fiscal_status_code' => $consult->cStat,
                    'fiscal_status_message' => $consult->xMotivo,
                    'response_xml' => $consult->rawXml ?? $locked->response_xml,
                ])->save();
            }

            return $locked->refresh();
        });

        return [
            'outcome' => 'inconclusive',
            'document' => $updated,
            'response' => $consult,
        ];
    }

    private function assertResponseMatchesEnvironment(SefazResponse $consult): void
    {
        if (blank($consult->rawXml)) {
            throw new DomainException('A consulta na SEFAZ não retornou o XML de resposta para confirmação.');
        }

        $xml = new DOMDocument;
        $xml->loadXML((string) $consult->rawXml, LIBXML_NONET);
        $environment = (new DOMXPath($xml))->evaluate('string(//*[local-name()="tpAmb"][1])');

        if ($environment !== (string) config('dfe.tp_amb')) {
            throw new DomainException('O ambiente retornado pela consulta da SEFAZ não corresponde ao ambiente atual.');
        }
    }
}
