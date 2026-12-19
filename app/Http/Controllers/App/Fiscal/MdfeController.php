<?php

namespace App\Http\Controllers\App\Fiscal;

use App\Enums\AnttCargoTypeEnum;
use App\Enums\CiotLineEnum;
use App\Enums\CiotStatusEnum;
use App\Enums\CteDocumentStatusEnum;
use App\Enums\FiscalDocumentStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Ciot;
use App\Models\CiotVehicle;
use App\Models\Company;
use App\Models\CteDocument;
use App\Models\CteEmissionBatch;
use App\Models\MdfeDocument;
use App\Models\MdfeDriver;
use App\Models\MdfeEvent;
use App\Services\Ciot\CloseCiot;
use App\Services\Ciot\PrefillCiotFromDocuments;
use App\Services\Ciot\PrepareMdfeDocument;
use App\Services\Cte\ReconcileMdfeDocument;
use App\Services\Dfe\CancelMdfeDocument;
use App\Services\Dfe\CloseTransportOperation;
use App\Services\Dfe\DeleteDraftMdfeDocument;
use App\Services\Dfe\DownloadFiscalDocumentArchive;
use App\Services\Dfe\EditRejectedMdfeDocument;
use App\Services\Dfe\GenerateDamdfePdf;
use App\Support\PtbrNumeric;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MdfeController extends Controller
{
    public function index(Request $request): Response
    {
        $chip = (string) $request->query('chip', 'all');
        $status = (string) $request->query('status', '');
        $fiscalStatus = (string) $request->query('fiscal_status', '');
        $sefazCode = (string) $request->query('fiscal_status_code', '');
        $search = trim((string) $request->query('search', ''));

        $query = MdfeDocument::query()
            ->with(['ciot', 'latestClosureEvent'])
            ->latest('created_at');

        if ($chip === 'authorized') {
            $query->where('fiscal_status_code', '100');
        } elseif ($chip === 'closed') {
            $query->where('fiscal_status_code', '132');
        } elseif ($chip === 'attention') {
            $query->where(function ($builder): void {
                $builder->whereIn('status', [
                    CteDocumentStatusEnum::REJECTED->value,
                    CteDocumentStatusEnum::FAILED_BEFORE_AUTHORIZATION->value,
                    CteDocumentStatusEnum::RECONCILIATION_REQUIRED->value,
                ])->orWhere(function ($nested): void {
                    $nested->where('fiscal_status_code', '132')
                        ->whereHas('ciot', fn ($c) => $c->where('status', CiotStatusEnum::ISSUED->value));
                });
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($fiscalStatus !== '') {
            $query->where('fiscal_status', $fiscalStatus);
        }

        if ($sefazCode !== '') {
            $query->where('fiscal_status_code', $sefazCode);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->whereLike('mdfe_number', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('access_key', "%{$search}%", caseSensitive: false);
            });
        }

        $documents = $query->paginate(15)->withQueryString()->through(
            fn (MdfeDocument $doc): array => $this->presentRow($doc)
        );

        return Inertia::render('Fiscal/Mdfe/Index', [
            'documents' => $documents,
            'filters' => [
                'chip' => $chip,
                'status' => $status,
                'fiscal_status' => $fiscalStatus,
                'fiscal_status_code' => $sefazCode,
                'search' => $search,
            ],
            'kpis' => [
                'total' => MdfeDocument::query()->count(),
                'open' => MdfeDocument::query()->where('fiscal_status_code', '100')->count(),
                'closed' => MdfeDocument::query()->where('fiscal_status_code', '132')->count(),
                'attention' => MdfeDocument::query()->whereIn('status', [
                    CteDocumentStatusEnum::REJECTED->value,
                    CteDocumentStatusEnum::FAILED_BEFORE_AUTHORIZATION->value,
                    CteDocumentStatusEnum::RECONCILIATION_REQUIRED->value,
                ])->count(),
            ],
            'status_options' => collect(CteDocumentStatusEnum::cases())
                ->map(static fn (CteDocumentStatusEnum $s): array => ['value' => $s->value, 'label' => $s->label()])
                ->values(),
            'default_period' => [
                'start' => now('America/Sao_Paulo')->subMonthNoOverflow()->startOfMonth()->format('Y-m-d'),
                'end' => now('America/Sao_Paulo')->subMonthNoOverflow()->endOfMonth()->format('Y-m-d'),
            ],
        ]);
    }

    public function create(Request $request, PrepareMdfeDocument $preparer): Response
    {
        $batchId = $request->integer('batch') ?: null;

        return Inertia::render('Fiscal/Mdfe/Form', $this->buildFormProps($preparer, $batchId));
    }

    public function edit(
        MdfeDocument $mdfeDocument,
        PrepareMdfeDocument $preparer,
        EditRejectedMdfeDocument $editor,
    ): Response|RedirectResponse {
        if (! $editor->canEdit($mdfeDocument)) {
            return redirect()
                ->route('app.fiscal.mdfe.show', $mdfeDocument)
                ->with('error', 'Apenas MDF-es com rejeição confirmada pela SEFAZ podem ser editados mantendo o mesmo número.');
        }

        $mdfeDocument->load(['cteDocuments', 'ciot']);
        $formData = $editor->formData($mdfeDocument);
        $props = $this->buildFormProps($preparer, $mdfeDocument->cte_emission_batch_id, $mdfeDocument);
        $props['editing'] = [
            'id' => $mdfeDocument->id,
            'mdfe_number' => $mdfeDocument->mdfe_number,
            'series' => $mdfeDocument->series,
            'error_code' => $mdfeDocument->error_code ?? $mdfeDocument->fiscal_status_code,
            'error_message' => $mdfeDocument->error_message ?? $mdfeDocument->fiscal_status_message,
            'form' => $formData,
        ];

        return Inertia::render('Fiscal/Mdfe/Form', $props);
    }

    public function update(
        Request $request,
        MdfeDocument $mdfeDocument,
        EditRejectedMdfeDocument $editor,
    ): RedirectResponse {
        if (! $editor->canEdit($mdfeDocument)) {
            return redirect()
                ->route('app.fiscal.mdfe.show', $mdfeDocument)
                ->with('error', 'Este MDF-e não pode mais ser editado.');
        }

        $payload = $request->all();

        if (is_array($payload['general_cargo'] ?? null) && filled($payload['general_cargo']['weight_kg'] ?? null)) {
            $payload['general_cargo']['weight_kg'] = PtbrNumeric::normalize($payload['general_cargo']['weight_kg']) ?? $payload['general_cargo']['weight_kg'];
        }

        if (($payload['ciot_mode'] ?? null) === 'new' && is_array($payload['new_ciot'] ?? null)) {
            $payload['new_ciot']['line'] = $payload['line'] ?? CiotLineEnum::VehicleRemoval->value;
            $payload['new_ciot']['distance_km'] = PtbrNumeric::normalize($payload['new_ciot']['distance_km'] ?? null) ?? '0';
            $payload['new_ciot']['freight_value'] = PtbrNumeric::normalize($payload['new_ciot']['freight_value'] ?? null) ?? '0';
            $payload['new_ciot']['cargo_weight_kg'] = filled($payload['new_ciot']['cargo_weight_kg'] ?? null)
                ? PtbrNumeric::normalize($payload['new_ciot']['cargo_weight_kg'])
                : null;
        }

        try {
            if (($payload['ciot_mode'] ?? null) === 'new') {
                $ciotEmission = $editor->createAndEmitReplacementCiot($mdfeDocument, $payload);

                if (! $ciotEmission->isIssued()) {
                    return back()->withInput()->with('error', $ciotEmission->message ?? 'Não foi possível emitir o novo CIOT na ANTT.');
                }

                $payload['ciot_mode'] = 'existing';
                $payload['ciot_id'] = $ciotEmission->ciot->id;
            }

            $saved = $editor->save($mdfeDocument, $payload);

            if ($request->boolean('save_and_retry')) {
                $editor->enqueue($saved);

                return redirect()
                    ->route('app.fiscal.mdfe.show', $saved)
                    ->with('success', 'Alterações salvas e MDF-e reenfileirado mantendo mesmo número e série.');
            }

            return redirect()
                ->route('app.fiscal.mdfe.show', $saved)
                ->with('success', 'Alterações do MDF-e salvas. Use "Reenviar MDF-e" para transmitir mantendo mesmo número e série.');
        } catch (Throwable $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFormProps(
        PrepareMdfeDocument $preparer,
        ?int $batchId,
        ?MdfeDocument $editingDocument = null,
    ): array {
        $eligibleCtesByLine = [];
        $eligibleCiotsByLine = [];

        foreach (CiotLineEnum::cases() as $line) {
            $ctes = $preparer
                ->eligibleCteDocuments($line, '', $batchId, 50)
                ->map(static fn (CteDocument $doc): array => [
                    'id' => $doc->id,
                    'label' => $preparer->cteOptionLabel($doc),
                ]);

            if ($editingDocument !== null) {
                $linkedCtes = $editingDocument->cteDocuments
                    ->filter(static fn (CteDocument $doc): bool => (string) ($doc->snapshot['line'] ?? CiotLineEnum::VehicleRemoval->value) === $line->value)
                    ->map(static fn (CteDocument $doc): array => [
                        'id' => $doc->id,
                        'label' => $preparer->cteOptionLabel($doc),
                    ]);
                $ctes = $linkedCtes->merge($ctes)->unique('id');
            }

            $eligibleCtesByLine[$line->value] = $ctes->values();

            $ciots = $preparer
                ->eligibleCiots($line, $batchId)
                ->map(static fn (Ciot $ciot): array => [
                    'id' => $ciot->id,
                    'label' => $preparer->ciotOptionLabel($ciot),
                ]);

            if ($editingDocument?->ciot !== null && $editingDocument->ciot->line?->value === $line->value) {
                $ciots = collect([[
                    'id' => $editingDocument->ciot->id,
                    'label' => $preparer->ciotOptionLabel($editingDocument->ciot),
                ]])->merge($ciots)->unique('id');
            }

            $eligibleCiotsByLine[$line->value] = $ciots->values();
        }

        return [
            'batch_id' => $batchId,
            'editing' => null,
            'line_options' => collect(CiotLineEnum::cases())
                ->map(static fn (CiotLineEnum $l): array => ['value' => $l->value, 'label' => $l->label()])
                ->values(),
            'eligible_ctes_by_line' => $eligibleCtesByLine,
            'eligible_ciots_by_line' => $eligibleCiotsByLine,
            'drivers' => MdfeDriver::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(static fn (MdfeDriver $d): array => [
                    'id' => $d->id,
                    'name' => $d->name,
                    'cpf_masked' => '***'.substr((string) $d->cpf, -5),
                    'line' => $d->line instanceof CiotLineEnum ? $d->line->value : (string) $d->line,
                    'is_default' => (bool) $d->is_default,
                ])
                ->values(),
            'companies' => Company::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'cnpj', 'city', 'state', 'ibge_code', 'zipcode'])
                ->map(static fn (Company $c): array => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'cnpj' => $c->cnpj,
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
                ->values(),
            'cargo_types' => AnttCargoTypeEnum::options(),
            'default_endorsement' => (string) config('dfe.mdfe.default_endorsement', ''),
            'is_homologation' => (string) config('dfe.tp_amb', '2') === '2',
            'defaults' => [
                'today' => today()->format('Y-m-d'),
                'tomorrow' => today()->addDay()->format('Y-m-d'),
                'ind_alto_desempenho' => (bool) config('ciot.defaults.ind_alto_desempenho', true),
                'ind_retorno_vazio' => (bool) config('ciot.defaults.ind_retorno_vazio', true),
                'composicao_veicular' => (bool) config('ciot.defaults.composicao_veicular', false),
            ],
        ];
    }

    public function prefillNewCiot(Request $request, PrefillCiotFromDocuments $prefiller): JsonResponse
    {
        $validated = $request->validate([
            'cte_document_ids' => ['required', 'array', 'min:1'],
            'cte_document_ids.*' => ['integer', 'exists:cte_documents,id'],
        ]);

        $documents = CteDocument::query()
            ->whereIn('id', $validated['cte_document_ids'])
            ->get();

        if ($documents->isEmpty()) {
            return response()->json(['message' => 'Nenhum CT-e selecionado.'], 422);
        }

        try {
            $result = $prefiller->handle($documents);
            $f = $result['form'] ?? [];
            $dest = is_array($f['destination'] ?? null) ? $f['destination'] : [];
            $firstPatio = collect($result['patios'] ?? [])->first();

            if ($dest === [] && $firstPatio !== null) {
                $dest = [
                    'cep' => $firstPatio->zipcode ?? '',
                    'cidade' => $firstPatio->city ?? '',
                    'uf' => $firstPatio->state ?? '',
                    'ibge' => $firstPatio->ibge_code ?? '',
                ];
            }

            $formatNum = static function (mixed $v): string {
                if ($v === null || $v === '') {
                    return '';
                }
                if (is_int($v) || is_float($v) || (is_string($v) && is_numeric($v))) {
                    return number_format((float) $v, 2, ',', '.');
                }
                $norm = PtbrNumeric::normalize((string) $v);

                return $norm !== null ? number_format((float) $norm, 2, ',', '.') : '';
            };

            return response()->json([
                'ranking' => $result['ranking'] ?? '',
                'warnings' => $result['warnings'] ?? [],
                'form' => [
                    'operation_type' => $f['operation_type'] ?? 'lotation',
                    'payer_id' => $f['payer_id'] ?? $firstPatio?->id,
                    'delivery_payer_id' => $f['delivery_payer_id'] ?? $firstPatio?->id,
                    'additional_payers' => $f['additional_payers'] ?? [],
                    'origin' => [
                        'cep' => (string) ($f['origin.cep'] ?? ($f['origin']['cep'] ?? '')),
                        'cidade' => (string) ($f['origin.cidade'] ?? ($f['origin']['cidade'] ?? '')),
                        'uf' => (string) ($f['origin.uf'] ?? ($f['origin']['uf'] ?? '')),
                        'ibge' => (string) ($f['origin.ibge'] ?? ($f['origin']['ibge'] ?? '')),
                    ],
                    'destination' => [
                        'cep' => (string) ($dest['cep'] ?? ''),
                        'cidade' => (string) ($dest['cidade'] ?? ''),
                        'uf' => (string) ($dest['uf'] ?? ''),
                        'ibge' => (string) ($dest['ibge'] ?? ''),
                    ],
                    'distance_km' => $formatNum($f['distance_km'] ?? null),
                    'freight_value' => $formatNum($f['freight_value'] ?? null),
                    'cargo_weight_kg' => $formatNum($f['cargo_weight_kg'] ?? null),
                ],
            ]);
        } catch (Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function store(Request $request, PrepareMdfeDocument $preparer): RedirectResponse
    {
        $batch = $request->integer('batch_id')
            ? CteEmissionBatch::query()->find($request->integer('batch_id'))
            : null;

        $payload = $request->all();

        if (is_array($payload['general_cargo'] ?? null) && filled($payload['general_cargo']['weight_kg'] ?? null)) {
            $payload['general_cargo']['weight_kg'] = PtbrNumeric::normalize($payload['general_cargo']['weight_kg']) ?? $payload['general_cargo']['weight_kg'];
        }

        if (($payload['ciot_mode'] ?? null) === 'new' && is_array($payload['new_ciot'] ?? null)) {
            $payload['new_ciot']['line'] = $payload['line'] ?? CiotLineEnum::VehicleRemoval->value;
            $payload['new_ciot']['distance_km'] = PtbrNumeric::normalize($payload['new_ciot']['distance_km'] ?? null) ?? '0';
            $payload['new_ciot']['freight_value'] = PtbrNumeric::normalize($payload['new_ciot']['freight_value'] ?? null) ?? '0';
            $payload['new_ciot']['cargo_weight_kg'] = filled($payload['new_ciot']['cargo_weight_kg'] ?? null)
                ? PtbrNumeric::normalize($payload['new_ciot']['cargo_weight_kg'])
                : null;
        }

        try {
            $result = $preparer->handle($payload, $batch);

            if ($result->mdfe !== null) {
                return redirect()->route('app.fiscal.mdfe.show', $result->mdfe)
                    ->with('success', 'MDF-e preparado e enfileirado para autorização.');
            }

            if ($result->ciot !== null) {
                return redirect()->route('app.fiscal.ciot.show', $result->ciot)
                    ->with('warning', $result->message ?? 'CIOT criado, mas o MDF-e não pôde ser enfileirado.');
            }

            return back()->withInput()->with('error', $result->message ?? 'Não foi possível preparar o MDF-e.');
        } catch (Throwable $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
    }

    public function show(
        MdfeDocument $mdfeDocument,
        EditRejectedMdfeDocument $rejectedEditor,
        DeleteDraftMdfeDocument $draftDeleter,
    ): Response {
        $mdfeDocument->load(['ciot', 'cteDocuments', 'events', 'latestClosureEvent']);
        $snapshot = is_array($mdfeDocument->snapshot) ? $mdfeDocument->snapshot : [];

        $canClose = $mdfeDocument->status === CteDocumentStatusEnum::AUTHORIZED
            && $mdfeDocument->emitter === 'direct'
            && filled($mdfeDocument->access_key)
            && filled($mdfeDocument->protocol)
            && $mdfeDocument->fiscal_status_code !== '132';

        $canResumeCiot = $mdfeDocument->fiscal_status_code === '132'
            && $mdfeDocument->ciot !== null
            && $mdfeDocument->ciot->status === CiotStatusEnum::ISSUED;

        $canCancel = $mdfeDocument->status === CteDocumentStatusEnum::AUTHORIZED
            && $mdfeDocument->emitter === 'direct'
            && filled($mdfeDocument->access_key)
            && filled($mdfeDocument->protocol)
            && ! in_array($mdfeDocument->fiscal_status_code, ['101', '132'], true);

        return Inertia::render('Fiscal/Mdfe/Show', [
            'document' => [
                'id' => $mdfeDocument->id,
                'mdfe_number' => $mdfeDocument->mdfe_number,
                'series' => $mdfeDocument->series,
                'status' => $mdfeDocument->status->value,
                'status_label' => $mdfeDocument->status->label(),
                'fiscal_status' => $mdfeDocument->fiscal_status?->value,
                'fiscal_status_label' => $this->fiscalStatusLabel($mdfeDocument->fiscal_status),
                'tone' => $this->statusTone($mdfeDocument),
                'access_key' => $mdfeDocument->access_key,
                'protocol' => $mdfeDocument->protocol,
                'fiscal_status_code' => $mdfeDocument->fiscal_status_code,
                'fiscal_status_message' => $mdfeDocument->fiscal_status_message,
                'error_code' => $mdfeDocument->error_code,
                'error_message' => $mdfeDocument->error_message,
                'authorized_at' => $mdfeDocument->authorized_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'created_at' => $mdfeDocument->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'batch_id' => $mdfeDocument->cte_emission_batch_id,
                'line_label' => $this->lineLabel((string) ($snapshot['line'] ?? 'vehicle_removal')),
                'origin_name' => $snapshot['origin']['name'] ?? '—',
                'destination_name' => $snapshot['destination']['name'] ?? '—',
                'driver_name' => $snapshot['vehicle']['drivers'][0]['name'] ?? '—',
                'vehicle_plate' => $snapshot['vehicle']['plate'] ?? '—',
                'cargo_value' => isset($snapshot['cargo']['value']) ? (float) $snapshot['cargo']['value'] : null,
                'cargo_weight_kg' => isset($snapshot['cargo']['weight_kg']) ? (float) $snapshot['cargo']['weight_kg'] : null,
                'freight_value' => isset($snapshot['payment']['contract_value']) ? (float) $snapshot['payment']['contract_value'] : null,
                'ciot' => $mdfeDocument->ciot ? [
                    'id' => $mdfeDocument->ciot->id,
                    'full_number' => $mdfeDocument->ciot->fullNumber() ?? $mdfeDocument->ciot->ciot_number ?? "#{$mdfeDocument->ciot->id}",
                    'status_label' => $mdfeDocument->ciot->status->label(),
                    'error_code' => $mdfeDocument->ciot->error_code,
                    'error_message' => $mdfeDocument->ciot->error_message,
                ] : null,
                'ctes' => $mdfeDocument->cteDocuments->map(static fn (CteDocument $c): array => [
                    'id' => $c->id,
                    'cte_number' => $c->cte_number,
                    'series' => $c->series,
                    'status_label' => $c->status->label(),
                    'fiscal_status_code' => $c->fiscal_status_code,
                    'access_key' => $c->access_key,
                ])->values(),
                'events' => $mdfeDocument->events->sortByDesc('id')->map(static fn (MdfeEvent $e): array => [
                    'id' => $e->id,
                    'event_type' => $e->event_type,
                    'attempt' => $e->attempt,
                    'status' => $e->status,
                    'protocol' => $e->protocol,
                    'error_code' => $e->error_code,
                    'error_message' => $e->error_message,
                    'has_xml' => filled($e->xml_path),
                    'created_at' => $e->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i:s'),
                ])->values(),
                'can' => [
                    'close' => $canClose,
                    'resume_ciot' => $canResumeCiot,
                    'cancel' => $canCancel,
                    'retry' => $rejectedEditor->canEdit($mdfeDocument),
                    'reconcile' => $mdfeDocument->status === CteDocumentStatusEnum::RECONCILIATION_REQUIRED && $mdfeDocument->emitter === 'direct',
                    'delete_draft' => $draftDeleter->canDelete($mdfeDocument),
                    'download_xml' => filled($mdfeDocument->xml_path),
                    'download_pdf' => filled($mdfeDocument->pdf_path) || filled($mdfeDocument->xml_path),
                ],
            ],
        ]);
    }

    public function close(MdfeDocument $mdfeDocument, CloseTransportOperation $closer): RedirectResponse
    {
        try {
            $result = $closer->handle($mdfeDocument);

            return back()->with('success', $result->message ?? 'Operação de encerramento processada.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function resumeCiotClosure(MdfeDocument $mdfeDocument, CloseCiot $closer): RedirectResponse
    {
        if ($mdfeDocument->ciot === null) {
            return back()->with('error', 'Este MDF-e não possui CIOT vinculado.');
        }

        try {
            $closer->handle($mdfeDocument->ciot);

            return back()->with('success', 'Encerramento do CIOT concluído na ANTT.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function cancel(Request $request, MdfeDocument $mdfeDocument, CancelMdfeDocument $canceler): RedirectResponse
    {
        $validated = $request->validate([
            'justification' => ['required', 'string', 'min:15', 'max:255'],
        ]);

        try {
            $canceler->handle($mdfeDocument, $validated['justification']);

            return back()->with('success', 'Evento de cancelamento do MDF-e enviado à SEFAZ.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function retry(MdfeDocument $mdfeDocument, EditRejectedMdfeDocument $editor): RedirectResponse
    {
        try {
            $editor->enqueue($mdfeDocument);

            return back()->with('success', 'MDF-e reenfileirado mantendo mesmo número e série.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function reconcile(Request $request, MdfeDocument $mdfeDocument, ReconcileMdfeDocument $reconciler): RedirectResponse
    {
        $validated = $request->validate([
            'access_key' => ['required', 'string', 'size:44'],
            'protocol' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $reconciler->handle($mdfeDocument, $validated['access_key'], $validated['protocol'] ?? null);

            return back()->with('success', 'MDF-e conciliado manualmente como Autorizado (100).');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function destroy(MdfeDocument $mdfeDocument, DeleteDraftMdfeDocument $deleter): RedirectResponse
    {
        try {
            $deleter->handle($mdfeDocument);

            return redirect()->route('app.fiscal.mdfe.index')->with('success', 'Rascunho de MDF-e excluído.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function downloadXml(MdfeDocument $mdfeDocument): StreamedResponse|RedirectResponse
    {
        if (blank($mdfeDocument->xml_path) || ! Storage::disk('dfe')->exists($mdfeDocument->xml_path)) {
            return back()->with('error', 'XML do MDF-e não disponível.');
        }

        return Storage::disk('dfe')->download(
            $mdfeDocument->xml_path,
            ($mdfeDocument->access_key ?: 'mdfe-'.$mdfeDocument->id).'-mdfe.xml',
        );
    }

    public function downloadDamdfe(MdfeDocument $mdfeDocument, GenerateDamdfePdf $generator): StreamedResponse|RedirectResponse
    {
        if ((blank($mdfeDocument->pdf_path) || ! Storage::disk('dfe')->exists((string) $mdfeDocument->pdf_path)) && filled($mdfeDocument->xml_path) && Storage::disk('dfe')->exists((string) $mdfeDocument->xml_path)) {
            try {
                $xml = (string) Storage::disk('dfe')->get((string) $mdfeDocument->xml_path);
                $pdfPath = $generator->generateForProc((string) $mdfeDocument->access_key, $xml);
                $mdfeDocument->forceFill(['pdf_path' => $pdfPath])->save();
            } catch (Throwable $exception) {
                return back()->with('error', $exception->getMessage());
            }
        }

        if (blank($mdfeDocument->pdf_path) || ! Storage::disk('dfe')->exists($mdfeDocument->pdf_path)) {
            return back()->with('error', 'DAMDFE não disponível.');
        }

        return Storage::disk('dfe')->download(
            $mdfeDocument->pdf_path,
            ($mdfeDocument->access_key ?: 'mdfe-'.$mdfeDocument->id).'-damdfe.pdf',
        );
    }

    public function downloadEventXml(MdfeDocument $mdfeDocument, MdfeEvent $event): StreamedResponse|RedirectResponse
    {
        if ($event->mdfe_document_id !== $mdfeDocument->id || blank($event->xml_path) || ! Storage::disk('dfe')->exists($event->xml_path)) {
            return back()->with('error', 'XML do evento não disponível.');
        }

        return Storage::disk('dfe')->download(
            $event->xml_path,
            "mdfe-{$mdfeDocument->id}-evento-{$event->event_type}-{$event->attempt}.xml",
        );
    }

    public function downloadXmlsByPeriod(Request $request, DownloadFiscalDocumentArchive $archiver): StreamedResponse|RedirectResponse
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $start = now('America/Sao_Paulo')->parse($validated['start_date'])->startOfDay()->utc();
        $end = now('America/Sao_Paulo')->parse($validated['end_date'])->endOfDay()->utc();

        $files = MdfeDocument::query()
            ->whereBetween('issued_at', [$start, $end])
            ->whereNotNull('xml_path')
            ->get()
            ->map(static fn (MdfeDocument $doc): array => [
                'path' => (string) $doc->xml_path,
                'name' => ($doc->access_key ?: 'mdfe-'.$doc->id).'-mdfe.xml',
            ]);

        $response = $archiver->handle($files, "mdfe-xmls-{$validated['start_date']}-a-{$validated['end_date']}.zip");

        if ($response === null) {
            return back()->with('warning', 'Nenhum XML de MDF-e encontrado no período informado.');
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRow(MdfeDocument $doc): array
    {
        $snapshot = is_array($doc->snapshot) ? $doc->snapshot : [];

        return [
            'id' => $doc->id,
            'mdfe_number' => $doc->mdfe_number ?? '—',
            'line_label' => $this->lineLabel((string) ($snapshot['line'] ?? 'vehicle_removal')),
            'status_label' => $doc->status->label(),
            'fiscal_status_label' => $this->fiscalStatusLabel($doc->fiscal_status),
            'tone' => $this->statusTone($doc),
            'cStat' => $doc->fiscal_status_code,
            'driver_name' => $snapshot['vehicle']['drivers'][0]['name'] ?? '—',
            'vehicle_plate' => $snapshot['vehicle']['plate'] ?? '—',
            'batch_id' => $doc->cte_emission_batch_id,
            'authorized_at' => $doc->authorized_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'created_at' => $doc->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'has_xml' => filled($doc->xml_path),
            'has_pdf' => filled($doc->pdf_path) || filled($doc->xml_path),
            'can_close' => $doc->status === CteDocumentStatusEnum::AUTHORIZED
                && $doc->emitter === 'direct'
                && filled($doc->access_key)
                && filled($doc->protocol)
                && $doc->fiscal_status_code !== '132',
            'can_resume_ciot' => $doc->fiscal_status_code === '132' && $doc->ciot?->status === CiotStatusEnum::ISSUED,
        ];
    }

    private function lineLabel(string $line): string
    {
        return match ($line) {
            'tank_alcohol' => 'Tanque de álcool',
            'general_cargo' => 'Carga geral',
            default => 'Remoção de veículos',
        };
    }

    private function fiscalStatusLabel(?FiscalDocumentStatusEnum $status): string
    {
        return match ($status) {
            FiscalDocumentStatusEnum::AUTHORIZED => 'Autorizado',
            FiscalDocumentStatusEnum::CLOSED => 'Encerrado',
            FiscalDocumentStatusEnum::CANCELLED => 'Cancelado',
            default => 'Não autorizado',
        };
    }

    private function statusTone(MdfeDocument $doc): string
    {
        if ($doc->fiscal_status === FiscalDocumentStatusEnum::CLOSED) {
            return $doc->ciot?->status === CiotStatusEnum::ISSUED ? 'warn' : 'good';
        }

        return match ($doc->status) {
            CteDocumentStatusEnum::AUTHORIZED => 'good',
            CteDocumentStatusEnum::QUEUED, CteDocumentStatusEnum::AUTHORIZING => 'processing',
            CteDocumentStatusEnum::RECONCILIATION_REQUIRED => 'warn',
            CteDocumentStatusEnum::REJECTED,
            CteDocumentStatusEnum::FAILED_BEFORE_AUTHORIZATION,
            CteDocumentStatusEnum::CANCELLED => 'bad',
            default => 'neutral',
        };
    }
}
