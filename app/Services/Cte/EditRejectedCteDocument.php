<?php

namespace App\Services\Cte;

use App\Enums\CteDocumentStatusEnum;
use App\Enums\CteEmissionBatchStatusEnum;
use App\Enums\FiscalDocumentStatusEnum;
use App\Jobs\EmitCteDirectJob;
use App\Models\CteDocument;
use App\Models\CteEmissionBatch;
use App\Services\Dfe\SefazException;
use App\Services\Dfe\SefazResponse;
use DomainException;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class EditRejectedCteDocument
{
    public function __construct(
        private AssertCteNfeOriginalsArchived $assertNfeOriginalsArchived,
        private ResolveCteSnapshot $snapshotResolver,
        private BuildCteXml $xmlBuilder,
        private ValidateGeneralCargoCteSnapshot $generalCargoValidator,
    ) {}

    public function canRetry(CteDocument $document): bool
    {
        return $document->status === CteDocumentStatusEnum::REJECTED
            && $document->fiscal_status === FiscalDocumentStatusEnum::NOT_AUTHORIZED
            && $document->emitter === 'direct'
            && $document->execution_mode === 'live'
            && blank($document->protocol)
            && $document->authorized_at === null
            && $document->issued_at === null
            && blank($document->xml_path)
            && (int) $document->fiscal_status_code >= 200
            && ! in_array((string) $document->fiscal_status_code, ['204', '539'], true)
            && filled($document->response_xml)
            && filled($document->cte_number)
            && filled($document->series);
    }

    public function canEdit(CteDocument $document): bool
    {
        return $this->canRetry($document)
            && in_array($this->line($document), ['tank_alcohol', 'general_cargo'], true);
    }

    public function canSupersede(CteDocument $document): bool
    {
        return $document->status === CteDocumentStatusEnum::REJECTED
            && $document->fiscal_status === FiscalDocumentStatusEnum::NOT_AUTHORIZED
            && $document->emitter === 'direct'
            && $document->execution_mode === 'live'
            && blank($document->protocol)
            && $document->authorized_at === null
            && $document->issued_at === null
            && blank($document->xml_path)
            && (int) $document->fiscal_status_code >= 200
            && filled($document->response_xml)
            && ! $document->mdfeDocuments()->exists()
            && ! $document->events()->exists();
    }

    /** @return array<string, mixed> */
    public function formData(CteDocument $document): array
    {
        $snapshot = (array) $document->snapshot;

        if ($this->line($document) === 'general_cargo') {
            return [
                'cfop' => (string) data_get($snapshot, 'cfop', ''),
                'freight' => [
                    'total' => (string) data_get($snapshot, 'freight.total', ''),
                    'receivable' => (string) data_get($snapshot, 'freight.receivable', ''),
                ],
                'cargo' => [
                    'value' => (string) data_get($snapshot, 'cargo.value', ''),
                    'predominant_product' => (string) data_get($snapshot, 'cargo.predominant_product', ''),
                    'other_category' => (string) data_get($snapshot, 'cargo.other_category', ''),
                    'measurements' => (array) data_get($snapshot, 'cargo.measurements', []),
                ],
            ];
        }

        return [
            'freight_value' => (string) data_get($snapshot, 'value', ''),
            'delivery_date' => (string) data_get($snapshot, 'dprev', ''),
        ];
    }

    /** @param array<string, mixed> $data */
    public function save(CteDocument $document, array $data): CteDocument
    {
        return DB::transaction(function () use ($document, $data): CteDocument {
            $locked = CteDocument::query()->lockForUpdate()->findOrFail($document->id);
            $this->assertConfirmedRejection($locked);

            $line = $this->line($locked);

            if (! in_array($line, ['tank_alcohol', 'general_cargo'], true)) {
                throw new DomainException('Somente CT-es de álcool ou avulsos rejeitados podem ser editados nesta tela.');
            }

            $snapshot = $line === 'general_cargo'
                ? $this->applyGeneralCargoEdits((array) $locked->snapshot, $data)
                : $this->applyAlcoholEdits($locked, (array) $locked->snapshot, $data);

            $this->validateXmlBuild($snapshot, $locked);
            $snapshot['last_rejected_attempt'] ??= $this->rejectedAttempt($locked);

            $locked->forceFill(['snapshot' => $snapshot])->save();

            return $locked->refresh();
        }, attempts: 3);
    }

    public function enqueue(CteDocument $document): CteDocument
    {
        return DB::transaction(function () use ($document): CteDocument {
            $locked = CteDocument::query()->lockForUpdate()->findOrFail($document->id);
            $this->assertConfirmedRejection($locked);

            $resolvedSnapshot = $this->snapshotResolver->handle($locked);
            $this->validateXmlBuild($resolvedSnapshot, $locked);

            $snapshot = (array) $locked->snapshot;
            $snapshot['last_rejected_attempt'] ??= $this->rejectedAttempt($locked);

            $locked->forceFill([
                'status' => CteDocumentStatusEnum::QUEUED,
                'snapshot' => $snapshot,
                'authorization_started_at' => null,
                'payload_xml' => null,
                'response_xml' => null,
                'digest_value' => null,
                'fiscal_status_code' => null,
                'fiscal_status_message' => null,
                'error_stage' => null,
                'error_code' => null,
                'error_message' => null,
                'result_payload_hash' => null,
            ])->save();

            $this->reopenBatchIfPresent($locked);
            EmitCteDirectJob::dispatch($locked->id)->afterCommit();

            return $locked->refresh();
        }, attempts: 3);
    }

    public function supersede(CteDocument $document, string $reason): CteDocument
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new DomainException('Informe um motivo entre 5 e 255 caracteres para marcar o CT-e como substituído.');
        }

        $updated = DB::transaction(function () use ($document, $reason): CteDocument {
            $locked = CteDocument::query()->lockForUpdate()->findOrFail($document->id);

            if (! $this->canSupersede($locked)) {
                throw new DomainException('Somente CT-es rejeitados sem autorização, eventos ou MDF-e vinculado podem ser marcados como substituídos.');
            }

            $locked->forceFill([
                'status' => CteDocumentStatusEnum::SUPERSEDED,
                'replacement_reason' => $reason,
            ])->save();

            return $locked->refresh();
        }, attempts: 3);

        if ($updated->batch !== null) {
            app(CteBatchStatusUpdater::class)->handle($updated->batch);
        }

        return $updated;
    }

    private function line(CteDocument $document): string
    {
        return (string) data_get($document->snapshot, 'line', 'vehicle_removal');
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyAlcoholEdits(CteDocument $document, array $snapshot, array $data): array
    {
        $freightCents = $this->parseDecimalCents((string) ($data['freight_value'] ?? ''), 2, 'valor do frete');

        if ($freightCents <= 0) {
            throw new DomainException('O valor do frete do CT-e deve ser maior que zero.');
        }

        $deliveryDate = trim((string) ($data['delivery_date'] ?? ''));

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $deliveryDate)) {
            throw new DomainException('A previsão de entrega deve usar o formato AAAA-MM-DD.');
        }

        [$year, $month, $day] = array_map('intval', explode('-', $deliveryDate));

        if (! checkdate($month, $day, $year)) {
            throw new DomainException('A previsão de entrega informada não é uma data válida.');
        }

        if ($deliveryDate < now('America/Sao_Paulo')->toDateString()) {
            throw new DomainException('A previsão de entrega não pode ser anterior à data de emissão.');
        }

        $this->assertNfeOriginalsArchived->handle($document);

        $snapshot['value'] = ExactDecimal::format($freightCents, 2);
        $snapshot['dprev'] = $deliveryDate;

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyGeneralCargoEdits(array $snapshot, array $data): array
    {
        $cargo = (array) ($data['cargo'] ?? []);
        $freight = (array) ($data['freight'] ?? []);
        $measurements = array_values(array_map(
            function (mixed $measurement): array {
                $unit = trim((string) data_get($measurement, 'unit', ''));

                return [
                    'unit' => $unit,
                    'measure' => trim((string) data_get($measurement, 'measure', '')),
                    'quantity' => $this->decimal(
                        data_get($measurement, 'quantity', ''),
                        $unit === '01' ? 2 : 4,
                        'quantidade da medida',
                    ),
                ];
            },
            (array) ($cargo['measurements'] ?? []),
        ));
        $grossWeight = collect($measurements)->first(fn (array $measurement): bool => $measurement['unit'] === '01'
            && mb_strtoupper($measurement['measure']) === 'PESO BRUTO');

        $snapshot['cfop'] = trim((string) ($data['cfop'] ?? ''));
        $snapshot['freight']['total'] = $this->decimal($freight['total'] ?? '', 2, 'valor total da prestação');
        $snapshot['freight']['receivable'] = $this->decimal($freight['receivable'] ?? '', 2, 'valor a receber');
        $snapshot['value'] = $snapshot['freight']['total'];
        $snapshot['cargo']['value'] = $this->decimal($cargo['value'] ?? '', 2, 'valor da carga');
        $snapshot['cargo']['predominant_product'] = trim((string) ($cargo['predominant_product'] ?? ''));
        $snapshot['cargo']['other_category'] = trim((string) ($cargo['other_category'] ?? ''));
        $snapshot['cargo']['measurements'] = $measurements;
        $snapshot['cargo_value'] = $snapshot['cargo']['value'];
        unset($snapshot['cargo']['weight_kg'], $snapshot['cargo_weight_kg']);

        if ($grossWeight !== null) {
            $snapshot['cargo']['weight_kg'] = $grossWeight['quantity'];
            $snapshot['cargo_weight_kg'] = $grossWeight['quantity'];
        }

        $this->generalCargoValidator->handle($snapshot, forEmission: true);

        return $snapshot;
    }

    /** @param array<string, mixed> $snapshot */
    private function validateXmlBuild(array $snapshot, CteDocument $document): void
    {
        $this->xmlBuilder->handle(
            snapshot: $snapshot,
            number: (int) $document->cte_number,
            serie: (int) $document->series,
            cct: filled($document->access_key) ? substr((string) $document->access_key, 35, 8) : null,
        );
    }

    private function assertConfirmedRejection(CteDocument $document): void
    {
        if (! $this->canRetry($document)) {
            throw new DomainException('Somente CT-e com rejeição confirmada e sem autorização pode ser editado ou reenviado.');
        }

        try {
            $response = SefazResponse::fromSoapXml((string) $document->response_xml);
        } catch (SefazException $exception) {
            throw new DomainException('Não foi possível confirmar a rejeição na resposta da SEFAZ.', previous: $exception);
        }

        $xml = new DOMDocument;
        $xml->loadXML((string) $document->response_xml, LIBXML_NONET);
        $environment = (new DOMXPath($xml))->evaluate('string(//*[local-name()="tpAmb"][1])');
        $key = (string) $document->access_key;

        if ($response->cStat !== (string) $document->fiscal_status_code
            || filled($response->protocol)
            || $environment !== (string) config('dfe.tp_amb')
            || ! preg_match('/^\d{44}$/', $key)
            || substr($key, 6, 14) !== (string) config('dfe.emit.cnpj')
            || substr($key, 20, 2) !== '57'
            || (int) substr($key, 22, 3) !== (int) $document->series
            || (int) substr($key, 25, 9) !== (int) $document->cte_number) {
            throw new DomainException('A rejeição, o emitente ou a numeração não correspondem ao ambiente atual.');
        }
    }

    private function reopenBatchIfPresent(CteDocument $document): void
    {
        if ($document->cte_emission_batch_id === null) {
            return;
        }

        CteEmissionBatch::query()
            ->whereKey($document->cte_emission_batch_id)
            ->whereIn('status', [
                CteEmissionBatchStatusEnum::COMPLETED,
                CteEmissionBatchStatusEnum::COMPLETED_WITH_ERRORS,
            ])
            ->update([
                'status' => CteEmissionBatchStatusEnum::PROCESSING->value,
                'completed_at' => null,
            ]);
    }

    /** @return array<string, mixed> */
    private function rejectedAttempt(CteDocument $document): array
    {
        return [
            'number' => $document->cte_number,
            'series' => $document->series,
            'access_key' => $document->access_key,
            'payload_xml' => $document->payload_xml,
            'response_xml' => $document->response_xml,
            'code' => $document->fiscal_status_code,
            'message' => $document->fiscal_status_message,
            'snapshot' => Arr::except((array) $document->snapshot, ['last_rejected_attempt']),
        ];
    }

    private function parseDecimalCents(string $value, int $scale, string $field): int
    {
        try {
            return ExactDecimal::parse($value, $scale, 'do CT-e', $field);
        } catch (DomainException $exception) {
            throw new DomainException("O campo {$field} deve conter um número válido com até {$scale} casas decimais.", previous: $exception);
        }
    }

    private function decimal(mixed $value, int $scale, string $field): string
    {
        return ExactDecimal::format($this->parseDecimalCents((string) $value, $scale, $field), $scale);
    }
}
