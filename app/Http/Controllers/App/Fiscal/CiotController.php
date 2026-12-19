<?php

namespace App\Http\Controllers\App\Fiscal;

use App\Enums\AnttCargoTypeEnum;
use App\Enums\CiotEmissionOutcome;
use App\Enums\CiotLineEnum;
use App\Enums\CiotOperationTypeEnum;
use App\Enums\CiotStatusEnum;
use App\Filament\Resources\CiotResource;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Fiscal\CancelCiotRequest;
use App\Http\Requests\App\Fiscal\SaveCiotRequest;
use App\Models\Ciot;
use App\Models\CiotVehicle;
use App\Models\Company;
use App\Models\CteEmissionBatch;
use App\Services\Ciot\CancelCiot;
use App\Services\Ciot\CloseCiot;
use App\Services\Ciot\EmitCiotDeclaration;
use App\Services\Ciot\PrefillCiotFromBatch;
use App\Support\PtbrNumeric;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CiotController extends Controller
{
    public function index(Request $request): Response
    {
        $chip = (string) $request->query('chip', 'all');
        $status = (string) $request->query('status', '');
        $line = (string) $request->query('line', '');
        $search = trim((string) $request->query('search', ''));

        $query = Ciot::query()->latest('created_at');

        if ($chip === 'open') {
            $query->where('status', CiotStatusEnum::ISSUED->value);
        } elseif ($chip === 'closed') {
            $query->where('status', CiotStatusEnum::CLOSED->value);
        } elseif ($chip === 'failed') {
            $query->where('status', CiotStatusEnum::FAILED->value);
        } elseif ($chip === 'draft') {
            $query->where('status', CiotStatusEnum::DRAFT->value);
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($line !== '') {
            $query->where('line', $line);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->whereLike('ciot_number', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('payer_name', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('delivery_payer_name', "%{$search}%", caseSensitive: false);
            });
        }

        $ciots = $query->paginate(15)->withQueryString()->through(
            fn (Ciot $ciot): array => $this->presentRow($ciot)
        );

        $oldestOpen = Ciot::query()
            ->where('status', CiotStatusEnum::ISSUED->value)
            ->oldest('issued_at')
            ->first();

        return Inertia::render('Fiscal/Ciot/Index', [
            'ciots' => $ciots,
            'filters' => [
                'chip' => $chip,
                'status' => $status,
                'line' => $line,
                'search' => $search,
            ],
            'kpis' => [
                'open' => Ciot::query()->where('status', CiotStatusEnum::ISSUED->value)->count(),
                'oldest_open' => $oldestOpen ? [
                    'number' => $oldestOpen->fullNumber() ?? $oldestOpen->ciot_number ?? "#{$oldestOpen->id}",
                    'date' => $oldestOpen->issued_at?->timezone('America/Sao_Paulo')->format('d/m/Y'),
                ] : null,
                'closed' => Ciot::query()->where('status', CiotStatusEnum::CLOSED->value)->count(),
                'failed' => Ciot::query()->where('status', CiotStatusEnum::FAILED->value)->count(),
                'draft' => Ciot::query()->where('status', CiotStatusEnum::DRAFT->value)->count(),
                'certificate' => $this->certificateStatus(),
            ],
            'status_options' => collect(CiotStatusEnum::cases())
                ->map(static fn (CiotStatusEnum $s): array => ['value' => $s->value, 'label' => $s->label()])
                ->values(),
            'line_options' => collect(CiotLineEnum::cases())
                ->map(static fn (CiotLineEnum $l): array => ['value' => $l->value, 'label' => $l->label()])
                ->values(),
        ]);
    }

    public function create(Request $request, PrefillCiotFromBatch $prefiller): Response
    {
        $batchId = $request->integer('batch') ?: null;
        $prefillData = null;

        if ($batchId !== null) {
            $batch = CteEmissionBatch::query()->find($batchId);
            if ($batch !== null) {
                try {
                    $result = $prefiller->handle($batch);
                    $f = $result['form'] ?? [];
                    $origins = collect($result['origins'] ?? [])->map(static fn ($city): array => [
                        'ibge_code' => (string) $city->ibge_code,
                        'name' => (string) $city->name,
                        'uf' => (string) $city->state,
                    ])->values();

                    $patios = collect($result['patios'] ?? []);
                    $firstPatio = $patios->first();
                    $firstOrigin = $origins->first();

                    $payerId = $f['payer_id'] ?? $firstPatio?->id;
                    $deliveryPayerId = $f['delivery_payer_id'] ?? $firstPatio?->id;

                    $originIbge = $f['origin.ibge'] ?? ($f['origin']['ibge'] ?? ($firstOrigin['ibge_code'] ?? ''));
                    $originCidade = $f['origin.cidade'] ?? ($f['origin']['cidade'] ?? ($firstOrigin['name'] ?? ''));
                    $originUf = $f['origin.uf'] ?? ($f['origin']['uf'] ?? ($firstOrigin['uf'] ?? ''));

                    $dest = is_array($f['destination'] ?? null) ? $f['destination'] : [];
                    if ($dest === [] && $firstPatio !== null) {
                        $dest = [
                            'cep' => $firstPatio->zipcode ?? '',
                            'cidade' => $firstPatio->city ?? '',
                            'uf' => $firstPatio->state ?? '',
                            'ibge' => $firstPatio->ibge_code ?? '',
                        ];
                    }

                    $prefillData = [
                        'batch_id' => $batch->id,
                        'ranking' => $result['ranking'] ?? '',
                        'warnings' => $result['warnings'] ?? [],
                        'origins' => $origins,
                        'line' => $f['line'] ?? CiotLineEnum::VehicleRemoval->value,
                        'operation_type' => $f['operation_type'] ?? CiotOperationTypeEnum::Lotation->value,
                        'payer_id' => $payerId,
                        'delivery_payer_id' => $deliveryPayerId,
                        'additional_payers' => $f['additional_payers'] ?? [],
                        'origin' => [
                            'cep' => (string) ($f['origin.cep'] ?? ($f['origin']['cep'] ?? '')),
                            'cidade' => (string) $originCidade,
                            'uf' => (string) $originUf,
                            'ibge' => (string) $originIbge,
                        ],
                        'destination' => [
                            'cep' => (string) ($dest['cep'] ?? ''),
                            'cidade' => (string) ($dest['cidade'] ?? ''),
                            'uf' => (string) ($dest['uf'] ?? ''),
                            'ibge' => (string) ($dest['ibge'] ?? ''),
                        ],
                        'distance_km' => isset($f['distance_km']) && is_numeric($f['distance_km'])
                            ? number_format((float) $f['distance_km'], 2, ',', '.')
                            : '',
                        'freight_value' => $this->formatPrefillDecimal($f['freight_value'] ?? null),
                        'cargo_weight_kg' => $this->formatPrefillDecimal($f['cargo_weight_kg'] ?? null),
                        'travel_start_at' => today()->format('Y-m-d'),
                        'travel_end_at' => today()->addDay()->format('Y-m-d'),
                    ];
                } catch (Throwable $exception) {
                    $prefillData = [
                        'batch_id' => $batch->id,
                        'ranking' => '',
                        'warnings' => [$exception->getMessage()],
                        'origins' => [],
                    ];
                }
            }
        }

        return Inertia::render('Fiscal/Ciot/Form', [
            'ciot' => null,
            'prefill' => $prefillData,
            ...$this->formReferenceData(onlyCopartYards: $batchId !== null),
        ]);
    }

    public function edit(Ciot $ciot): Response|RedirectResponse
    {
        if (! in_array($ciot->status, [CiotStatusEnum::DRAFT, CiotStatusEnum::FAILED], true)) {
            return redirect()->route('app.fiscal.ciot.show', $ciot)
                ->with('warning', 'Somente CIOTs em rascunho ou com falha podem ser editados.');
        }

        $savedPlates = collect($ciot->vehicles ?? [])->pluck('placa')->filter()->all();
        $vehicleIds = CiotVehicle::query()->whereIn('plate', $savedPlates)->pluck('id')->all();

        return Inertia::render('Fiscal/Ciot/Form', [
            'ciot' => [
                'id' => $ciot->id,
                'line' => $ciot->line?->value ?? CiotLineEnum::VehicleRemoval->value,
                'operation_type' => $ciot->operation_type?->value ?? CiotOperationTypeEnum::Lotation->value,
                'payer_id' => $ciot->payer_id,
                'delivery_payer_id' => $ciot->delivery_payer_id,
                'additional_payers' => $ciot->additional_payers ?? [],
                'origin' => [
                    'cep' => $ciot->origin['cep'] ?? '',
                    'cidade' => $ciot->origin['cidade'] ?? '',
                    'uf' => $ciot->origin['uf'] ?? '',
                    'ibge' => $ciot->origin['ibge'] ?? '',
                ],
                'destination' => [
                    'cep' => $ciot->destination['cep'] ?? '',
                    'cidade' => $ciot->destination['cidade'] ?? '',
                    'uf' => $ciot->destination['uf'] ?? '',
                    'ibge' => $ciot->destination['ibge'] ?? '',
                ],
                'distance_km' => number_format((float) $ciot->distance_km, 2, ',', '.'),
                'freight_value' => number_format(((int) $ciot->freight_value_cents) / 100, 2, ',', '.'),
                'cargo_weight_kg' => $ciot->cargo_weight_kg !== null ? number_format((float) $ciot->cargo_weight_kg, 2, ',', '.') : '',
                'vehicle_ids' => $vehicleIds,
                'travel_start_at' => $ciot->travel_start_at?->format('Y-m-d') ?? today()->format('Y-m-d'),
                'travel_end_at' => $ciot->travel_end_at?->format('Y-m-d') ?? today()->addDay()->format('Y-m-d'),
                'indicators' => [
                    'ind_alto_desempenho' => (bool) ($ciot->indicators['ind_alto_desempenho'] ?? config('ciot.defaults.ind_alto_desempenho', true)),
                    'ind_retorno_vazio' => (bool) ($ciot->indicators['ind_retorno_vazio'] ?? config('ciot.defaults.ind_retorno_vazio', true)),
                    'composicao_veicular' => (bool) ($ciot->indicators['composicao_veicular'] ?? config('ciot.defaults.composicao_veicular', false)),
                ],
            ],
            ...$this->formReferenceData(),
        ]);
    }

    public function store(SaveCiotRequest $request, EmitCiotDeclaration $emitter): RedirectResponse
    {
        $emitNow = (bool) $request->boolean('emit_now');

        try {
            $payload = $this->prepareAttributes($request->validated());
            $payload['public_id'] = Str::uuid()->toString();
            $payload['status'] = CiotStatusEnum::DRAFT->value;
            if ($request->integer('cte_emission_batch_id') > 0) {
                $payload['cte_emission_batch_id'] = $request->integer('cte_emission_batch_id');
            }
            $ciot = Ciot::query()->create($payload);
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        if ($emitNow) {
            return $this->runSyncEmission($ciot, $emitter);
        }

        return redirect()->route('app.fiscal.ciot.show', $ciot)
            ->with('success', 'Rascunho de CIOT criado com sucesso.');
    }

    public function update(SaveCiotRequest $request, Ciot $ciot, EmitCiotDeclaration $emitter): RedirectResponse
    {
        if (! in_array($ciot->status, [CiotStatusEnum::DRAFT, CiotStatusEnum::FAILED], true)) {
            return redirect()->route('app.fiscal.ciot.show', $ciot)
                ->with('error', 'Este CIOT não pode mais ser editado.');
        }

        $emitNow = (bool) $request->boolean('emit_now');

        try {
            $payload = $this->prepareAttributes($request->validated());
            $ciot->update($payload);
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        if ($emitNow) {
            return $this->runSyncEmission($ciot->refresh(), $emitter);
        }

        return redirect()->route('app.fiscal.ciot.show', $ciot)
            ->with('success', 'Alterações do CIOT salvas.');
    }

    public function show(Ciot $ciot): Response
    {
        $ciot->load(['cteEmissionBatch', 'mdfeDocuments']);
        $synthetic = $ciot->isSyntheticHomologation();

        return Inertia::render('Fiscal/Ciot/Show', [
            'ciot' => [
                'id' => $ciot->id,
                'ciot_number' => $ciot->ciot_number,
                'full_number' => $ciot->fullNumber(),
                'status' => $ciot->status->value,
                'status_label' => $synthetic ? 'Sintético (homologação)' : $ciot->status->label(),
                'tone' => $this->statusTone($ciot->status, $synthetic),
                'synthetic' => $synthetic,
                'line_label' => $ciot->line?->label() ?? '—',
                'operation_label' => $ciot->operation_type?->label() ?? '—',
                'protocol' => $ciot->protocol,
                'id_operacao_transporte' => $ciot->id_operacao_transporte,
                'carrier_notice' => $ciot->carrier_notice,
                'payer_name' => $ciot->payer_name,
                'payer_cnpj' => $ciot->payer_cnpj,
                'delivery_payer_name' => $ciot->delivery_payer_name,
                'delivery_payer_cnpj' => $ciot->delivery_payer_cnpj,
                'additional_payers' => $ciot->additional_payers ?? [],
                'origin' => $ciot->origin,
                'destination' => $ciot->destination,
                'distance_km' => (float) $ciot->distance_km,
                'freight_value_cents' => (int) $ciot->freight_value_cents,
                'cargo_weight_kg' => $ciot->cargo_weight_kg !== null ? (float) $ciot->cargo_weight_kg : null,
                'vehicles' => $ciot->vehicles ?? [],
                'indicators' => $ciot->indicators ?? [],
                'travel_start_at' => $ciot->travel_start_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'travel_end_at' => $ciot->travel_end_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'issued_at' => $ciot->issued_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'closed_at' => $ciot->closed_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'canceled_at' => $ciot->canceled_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'created_at' => $ciot->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'cancel_reason' => $ciot->cancel_reason,
                'error_code' => $ciot->error_code,
                'error_message' => $ciot->error_message,
                'response' => $ciot->response,
                'batch_id' => $ciot->cte_emission_batch_id,
                'mdfes' => $ciot->mdfeDocuments->map(static fn ($m): array => [
                    'id' => $m->id,
                    'mdfe_number' => $m->mdfe_number,
                    'status' => $m->status?->label() ?? '—',
                ])->values(),
                'can' => [
                    'edit' => in_array($ciot->status, [CiotStatusEnum::DRAFT, CiotStatusEnum::FAILED], true),
                    'emit' => in_array($ciot->status, [CiotStatusEnum::DRAFT, CiotStatusEnum::FAILED], true),
                    'close' => $ciot->status === CiotStatusEnum::ISSUED && ! $synthetic,
                    'cancel' => $ciot->status === CiotStatusEnum::ISSUED && ! $synthetic,
                    'delete' => in_array($ciot->status, [CiotStatusEnum::DRAFT, CiotStatusEnum::FAILED, CiotStatusEnum::CANCELED], true),
                ],
            ],
        ]);
    }

    public function emit(Request $request, Ciot $ciot, EmitCiotDeclaration $emitter): RedirectResponse
    {
        if ($request->boolean('async')) {
            $result = $emitter->enqueue($ciot);

            return back()->with(
                $result->outcome === CiotEmissionOutcome::Enqueued ? 'success' : 'error',
                $result->outcome === CiotEmissionOutcome::Enqueued
                    ? 'Emissão do CIOT enfileirada.'
                    : ($result->message ?? 'Não foi possível enfileirar o CIOT.'),
            );
        }

        return $this->runSyncEmission($ciot, $emitter);
    }

    public function close(Ciot $ciot, CloseCiot $closer): RedirectResponse
    {
        try {
            $closer->handle($ciot);

            return back()->with('success', 'CIOT encerrado com sucesso na ANTT.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function cancel(CancelCiotRequest $request, Ciot $ciot, CancelCiot $canceler): RedirectResponse
    {
        try {
            $canceler->handle($ciot, (string) $request->validated('motivo'));

            return back()->with('success', 'CIOT cancelado com sucesso na ANTT.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function destroy(Ciot $ciot): RedirectResponse
    {
        if (! in_array($ciot->status, [CiotStatusEnum::DRAFT, CiotStatusEnum::FAILED, CiotStatusEnum::CANCELED], true)) {
            return back()->with('error', 'Somente CIOTs em rascunho, com falha ou cancelados podem ser excluídos.');
        }

        $ciot->delete();

        return redirect()->route('app.fiscal.ciot.index')
            ->with('success', 'CIOT excluído.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function prepareAttributes(array $validated): array
    {
        unset($validated['emit_now']);
        $validated['distance_km'] = PtbrNumeric::normalize($validated['distance_km']) ?? '0';

        if (filled($validated['cargo_weight_kg'] ?? null)) {
            $validated['cargo_weight_kg'] = PtbrNumeric::normalize($validated['cargo_weight_kg']);
        } else {
            $validated['cargo_weight_kg'] = null;
        }

        return CiotResource::transformFormData($validated);
    }

    private function runSyncEmission(Ciot $ciot, EmitCiotDeclaration $emitter): RedirectResponse
    {
        $result = $emitter->emit($ciot);

        return match ($result->outcome) {
            CiotEmissionOutcome::Issued => redirect()->route('app.fiscal.ciot.show', $ciot)
                ->with('success', 'CIOT emitido: '.($ciot->refresh()->fullNumber() ?? $ciot->ciot_number)),
            CiotEmissionOutcome::Queued, CiotEmissionOutcome::Enqueued => redirect()->route('app.fiscal.ciot.show', $ciot)
                ->with('warning', 'Emissão do CIOT em processamento na fila.'),
            default => redirect()->route('app.fiscal.ciot.show', $ciot)
                ->with('error', $result->message ?? 'Falha ao emitir CIOT na ANTT.'),
        };
    }

    private function formatPrefillDecimal(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return number_format((float) $value, 2, ',', '.');
        }

        $normalized = PtbrNumeric::normalize((string) $value);

        return $normalized !== null ? number_format((float) $normalized, 2, ',', '.') : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function formReferenceData(bool $onlyCopartYards = false): array
    {
        $companiesQuery = Company::query()->where('is_active', true)->orderBy('name');

        if ($onlyCopartYards && Company::query()->where('is_active', true)->where('is_copart_yard', true)->exists()) {
            $companiesQuery->where('is_copart_yard', true);
        }

        return [
            'companies' => $companiesQuery
                ->get(['id', 'name', 'cnpj', 'ie', 'city', 'state', 'ibge_code', 'zipcode'])
                ->map(static fn (Company $c): array => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'cnpj' => $c->cnpj,
                    'ie' => $c->ie,
                    'city' => $c->city,
                    'state' => $c->state,
                    'ibge_code' => $c->ibge_code,
                    'cep' => $c->zipcode,
                ])
                ->values(),
            'vehicles' => CiotVehicle::query()
                ->where('is_active', true)
                ->orderBy('plate')
                ->get(['id', 'plate', 'type', 'axles', 'line', 'tare_kg', 'uf'])
                ->map(static fn (CiotVehicle $v): array => [
                    'id' => $v->id,
                    'plate' => $v->plate,
                    'type' => $v->type,
                    'axles' => (int) $v->axles,
                    'line' => $v->line,
                    'tare_kg' => $v->tare_kg !== null ? (int) $v->tare_kg : null,
                    'uf' => $v->uf,
                ])
                ->values(),
            'cargo_types' => AnttCargoTypeEnum::options(),
            'line_options' => collect(CiotLineEnum::cases())
                ->map(static fn (CiotLineEnum $l): array => ['value' => $l->value, 'label' => $l->label()])
                ->values(),
            'defaults' => [
                'ind_alto_desempenho' => (bool) config('ciot.defaults.ind_alto_desempenho', true),
                'ind_retorno_vazio' => (bool) config('ciot.defaults.ind_retorno_vazio', true),
                'composicao_veicular' => (bool) config('ciot.defaults.composicao_veicular', false),
                'today' => today()->format('Y-m-d'),
                'tomorrow' => today()->addDay()->format('Y-m-d'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRow(Ciot $ciot): array
    {
        $synthetic = $ciot->isSyntheticHomologation();

        return [
            'id' => $ciot->id,
            'ciot_number' => $ciot->ciot_number ?? '—',
            'full_number' => $ciot->fullNumber(),
            'status' => $ciot->status->value,
            'status_label' => $synthetic ? 'Sintético (homologação)' : $ciot->status->label(),
            'tone' => $this->statusTone($ciot->status, $synthetic),
            'synthetic' => $synthetic,
            'line_label' => $ciot->line?->label() ?? '—',
            'operation_label' => $ciot->operation_type?->label() ?? '—',
            'payer_name' => $ciot->payer_name ?? '—',
            'origin_summary' => ($ciot->origin['cidade'] ?? '—').'/'.($ciot->origin['uf'] ?? '—'),
            'destination_summary' => ($ciot->destination['cidade'] ?? '—').'/'.($ciot->destination['uf'] ?? '—'),
            'freight_value_cents' => (int) $ciot->freight_value_cents,
            'issued_at' => $ciot->issued_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'created_at' => $ciot->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'can' => [
                'emit' => in_array($ciot->status, [CiotStatusEnum::DRAFT, CiotStatusEnum::FAILED], true),
                'close' => $ciot->status === CiotStatusEnum::ISSUED && ! $synthetic,
                'cancel' => $ciot->status === CiotStatusEnum::ISSUED && ! $synthetic,
                'delete' => in_array($ciot->status, [CiotStatusEnum::DRAFT, CiotStatusEnum::FAILED, CiotStatusEnum::CANCELED], true),
            ],
        ];
    }

    private function statusTone(CiotStatusEnum $status, bool $synthetic): string
    {
        if ($synthetic) {
            return 'warn';
        }

        return match ($status) {
            CiotStatusEnum::CLOSED => 'good',
            CiotStatusEnum::ISSUED => 'warn',
            CiotStatusEnum::PENDING => 'processing',
            CiotStatusEnum::FAILED, CiotStatusEnum::CANCELED => 'bad',
            CiotStatusEnum::DRAFT => 'neutral',
        };
    }

    /**
     * @return array{value: string, footnote: string, tone: string}
     */
    private function certificateStatus(): array
    {
        $validTo = config('ciot.cert_valid_to');
        $certPath = config('ciot.cert_path');
        $certPassword = config('ciot.cert_password');

        $expiresAt = null;
        if (is_string($certPath) && is_file($certPath) && is_string($certPassword)) {
            $certs = [];
            if (@openssl_pkcs12_read((string) file_get_contents($certPath), $certs, $certPassword) && isset($certs['cert'])) {
                $parsed = @openssl_x509_parse($certs['cert']);
                if (isset($parsed['validTo_time_t'])) {
                    $expiresAt = CarbonImmutable::createFromTimestamp((int) $parsed['validTo_time_t']);
                }
            }
        }

        if ($expiresAt === null && is_string($validTo) && $validTo !== '') {
            try {
                $expiresAt = CarbonImmutable::parse($validTo);
            } catch (Throwable) {
                $expiresAt = null;
            }
        }

        if ($expiresAt === null) {
            return [
                'value' => 'Não configurado',
                'footnote' => 'Defina CIOT_CERT_PATH e CIOT_CERT_PASSWORD',
                'tone' => 'neutral',
            ];
        }

        $days = (int) now()->diffInDays($expiresAt, false);

        if ($days <= 0) {
            return [
                'value' => 'Vencido',
                'footnote' => 'Venceu em '.$expiresAt->format('d/m/Y'),
                'tone' => 'bad',
            ];
        }

        return [
            'value' => "{$days} dias",
            'footnote' => 'Vence em '.$expiresAt->format('d/m/Y'),
            'tone' => $days <= 60 ? 'warn' : 'good',
        ];
    }
}
