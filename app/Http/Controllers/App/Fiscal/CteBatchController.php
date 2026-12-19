<?php

namespace App\Http\Controllers\App\Fiscal;

use App\Enums\CteDocumentStatusEnum;
use App\Enums\CteEmissionBatchStatusEnum;
use App\Enums\FiscalDocumentStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Company;
use App\Models\CteDocument;
use App\Models\CteEmissionBatch;
use App\Models\Register;
use App\Services\Cte\ApproveCteEmissionBatch;
use App\Services\Cte\CheckCteBatchParties;
use App\Services\Cte\CreateCteEmissionBatch;
use App\Services\Cte\DeleteDraftCteEmissionBatch;
use App\Services\Cte\RemoveDraftCteDocument;
use App\Services\Cte\SaveCteFiscalAlias;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CteBatchController extends Controller
{
    public function index(Request $request): Response
    {
        $chip = (string) $request->query('chip', 'all');
        $search = trim((string) $request->query('search', ''));

        $query = CteEmissionBatch::query()
            ->with(['creator', 'ciots', 'mdfeDocuments'])
            ->withCount('documents')
            ->latest('created_at');

        if ($chip !== 'all') {
            $query->where('status', $chip);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->whereHas('creator', fn ($u) => $u->whereLike('name', "%{$search}%", caseSensitive: false));
                if (ctype_digit($search)) {
                    $builder->orWhere('id', (int) $search);
                }
            });
        }

        $batches = $query->paginate(15)->withQueryString()->through(
            fn (CteEmissionBatch $batch): array => [
                'id' => $batch->id,
                'status' => $batch->status->value,
                'status_label' => $batch->status->label(),
                'tone' => $this->statusTone($batch->status),
                'execution_mode' => $batch->execution_mode,
                'execution_label' => $batch->execution_mode === 'dry_run' ? 'Simulação' : 'Emissão real',
                'creator_name' => $batch->creator?->name ?? '—',
                'documents_count' => (int) $batch->documents_count,
                'approved_at' => $batch->approved_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'created_at' => $batch->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'latest_ciot' => $batch->ciots->last() ? [
                    'id' => $batch->ciots->last()->id,
                    'status_label' => $batch->ciots->last()->status->label(),
                ] : null,
                'latest_mdfe' => $batch->mdfeDocuments->last() ? [
                    'id' => $batch->mdfeDocuments->last()->id,
                    'mdfe_number' => $batch->mdfeDocuments->last()->mdfe_number,
                    'status_label' => $batch->mdfeDocuments->last()->status->label(),
                ] : null,
                'can_delete' => $batch->status === CteEmissionBatchStatusEnum::DRAFT,
            ]
        );

        return Inertia::render('Fiscal/CteBatches/Index', [
            'batches' => $batches,
            'filters' => [
                'chip' => $chip,
                'search' => $search,
            ],
            'kpis' => [
                'total' => CteEmissionBatch::query()->count(),
                'draft' => CteEmissionBatch::query()->where('status', CteEmissionBatchStatusEnum::DRAFT->value)->count(),
                'completed' => CteEmissionBatch::query()->where('status', CteEmissionBatchStatusEnum::COMPLETED->value)->count(),
                'errors' => CteEmissionBatch::query()->where('status', CteEmissionBatchStatusEnum::COMPLETED_WITH_ERRORS->value)->count(),
            ],
        ]);
    }

    public function show(
        CteEmissionBatch $cteEmissionBatch,
        CheckCteBatchParties $partyChecker,
        DeleteDraftCteEmissionBatch $batchDeleter,
        RemoveDraftCteDocument $draftRemover,
    ): Response {
        $cteEmissionBatch->load(['creator', 'approver', 'documents.register', 'ciots', 'mdfeDocuments']);
        $partyReport = $partyChecker->report($cteEmissionBatch);
        $partyReady = $partyChecker->isReady($cteEmissionBatch);
        $partySummary = $partyChecker->summary($cteEmissionBatch);

        $cityByIbge = City::query()
            ->whereIn(
                'ibge_code',
                collect($partyReport)
                    ->map(static fn (array $r): ?string => $r['destination']['city']['ibge'] ?? null)
                    ->filter()
                    ->unique()
                    ->all()
            )
            ->get(['id', 'ibge_code', 'name', 'state'])
            ->keyBy('ibge_code');

        return Inertia::render('Fiscal/CteBatches/Show', [
            'batch' => [
                'id' => $cteEmissionBatch->id,
                'status' => $cteEmissionBatch->status->value,
                'status_label' => $cteEmissionBatch->status->label(),
                'tone' => $this->statusTone($cteEmissionBatch->status),
                'execution_mode' => $cteEmissionBatch->execution_mode,
                'execution_label' => $cteEmissionBatch->execution_mode === 'dry_run' ? 'Simulação' : 'Emissão real',
                'creator_name' => $cteEmissionBatch->creator?->name ?? '—',
                'approver_name' => $cteEmissionBatch->approver?->name ?? '—',
                'approved_at' => $cteEmissionBatch->approved_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'created_at' => $cteEmissionBatch->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'cargo_fipe_cents' => $cteEmissionBatch->totalCargoValueInCents(),
                'freight_total_cents' => $cteEmissionBatch->totalTransportValueInCents(),
                'party_ready' => $partyReady,
                'party_summary' => $partySummary,
                'ciots' => $cteEmissionBatch->ciots->map(static fn ($ciot): array => [
                    'id' => $ciot->id,
                    'full_number' => $ciot->fullNumber() ?? $ciot->ciot_number ?? "#{$ciot->id}",
                    'status' => $ciot->status->value,
                    'status_label' => $ciot->status->label(),
                    'error_message' => $ciot->error_message,
                ])->values(),
                'mdfes' => $cteEmissionBatch->mdfeDocuments->map(static fn ($mdfe): array => [
                    'id' => $mdfe->id,
                    'mdfe_number' => $mdfe->mdfe_number,
                    'status' => $mdfe->status->value,
                    'status_label' => $mdfe->status->label(),
                    'fiscal_status_code' => $mdfe->fiscal_status_code,
                    'access_key' => $mdfe->access_key,
                ])->values(),
                'documents' => $cteEmissionBatch->documents->map(static function (CteDocument $doc) use ($partyReport, $cityByIbge, $draftRemover): array {
                    $check = $partyReport[$doc->id] ?? null;
                    $senderCompanyId = $check['sender']['company_id'] ?? ($doc->snapshot['rem_company_id'] ?? null);
                    $destCompanyId = $check['destination']['company_id'] ?? ($doc->snapshot['dest_company_id'] ?? null);
                    $destCityInfo = $check['destination']['city'] ?? null;
                    $destCityModel = isset($destCityInfo['ibge']) ? $cityByIbge->get($destCityInfo['ibge']) : null;
                    $destCityId = $check['destination']['city_id'] ?? $destCityModel?->id;

                    $reviewLabel = $doc->status !== CteDocumentStatusEnum::DRAFT
                        ? ($doc->status === CteDocumentStatusEnum::AUTHORIZED ? 'Já emitido' : $doc->status->label())
                        : (($check['ready'] ?? false) ? 'Pronto' : 'Pendente');

                    $reviewTone = match ($doc->status) {
                        CteDocumentStatusEnum::DRAFT => $reviewLabel === 'Pronto' ? 'good' : 'warn',
                        CteDocumentStatusEnum::AUTHORIZED => 'good',
                        CteDocumentStatusEnum::REJECTED, CteDocumentStatusEnum::FAILED_BEFORE_AUTHORIZATION, CteDocumentStatusEnum::CANCELLED => 'bad',
                        default => 'neutral',
                    };

                    $reg = $doc->register;

                    return [
                        'id' => $doc->id,
                        'cte_number' => $doc->cte_number,
                        'status' => $doc->status->value,
                        'status_label' => $doc->status->label(),
                        'review_label' => $reviewLabel,
                        'review_tone' => $reviewTone,
                        'review_errors' => $check['errors'] ?? [],
                        'plate' => $reg?->vehicle_plate ?? ($doc->snapshot['vehicle_plate'] ?? '—'),
                        'register_id' => $doc->register_id,
                        'origin_city' => $doc->snapshot['origin_city'] ?? ($doc->snapshot['origin']['name'] ?? '—'),
                        'destination_city' => $doc->snapshot['destination_city'] ?? ($doc->snapshot['destination']['name'] ?? '—'),
                        'insurance' => $doc->snapshot['insurance'] ?? '—',
                        'confirmed_sender' => [
                            'company_id' => $senderCompanyId !== null ? (int) $senderCompanyId : null,
                            'name' => $check['sender']['party']['xNome'] ?? ($doc->snapshot['rem']['xNome'] ?? null),
                            'cnpj' => $check['sender']['party']['cnpj'] ?? ($doc->snapshot['rem']['cnpj'] ?? null),
                            'error' => $check['sender']['error'] ?? null,
                        ],
                        'confirmed_destination' => [
                            'company_id' => $destCompanyId !== null ? (int) $destCompanyId : null,
                            'name' => $check['destination']['party']['xNome'] ?? ($doc->snapshot['dest']['xNome'] ?? null),
                            'cnpj' => $check['destination']['party']['cnpj'] ?? ($doc->snapshot['dest']['cnpj'] ?? null),
                            'city_id' => $destCityId !== null ? (int) $destCityId : null,
                            'city_ibge' => $destCityInfo['ibge'] ?? ($doc->snapshot['destination']['ibge'] ?? null),
                            'city_name' => $destCityInfo['name'] ?? ($doc->snapshot['destination']['name'] ?? null),
                            'city_uf' => $destCityInfo['uf'] ?? ($doc->snapshot['destination']['uf'] ?? null),
                            'error' => $check['destination']['error'] ?? null,
                        ],
                        'register_detail' => $reg ? [
                            'id' => $reg->id,
                            'vehicle_id' => $reg->vehicle_id,
                            'vehicle_plate' => $reg->vehicle_plate,
                            'vehicle_model' => $reg->vehicle_model,
                            'insurance' => $reg->insurance,
                            'origin_city' => $reg->origin_city,
                            'destination_city' => $reg->destination_city,
                            'destination_display' => filled($reg->insurance)
                                ? "{$reg->destination_city} - {$reg->insurance}"
                                : (string) $reg->destination_city,
                            'deadline_withdraw' => $reg->deadline_withdraw?->format('d/m') ?? '—',
                            'deadline_delivery' => $reg->deadline_delivery?->format('d/m') ?? '—',
                            'tow_yard' => $reg->tow_yard,
                            'condition' => $reg->condition,
                            'payment_code' => $reg->payment_code,
                            'fipe_value' => $reg->fipe_value !== null ? (float) $reg->fipe_value : null,
                            'value' => $reg->value !== null ? (float) $reg->value : null,
                            'status' => is_object($reg->status) && method_exists($reg->status, 'labelPt')
                                ? $reg->status->labelPt()
                                : (is_object($reg->status) && method_exists($reg->status, 'label') ? $reg->status->label() : (string) ($reg->status ?? '—')),
                            'colors' => [
                                'vehicle_plate_color' => $reg->vehicle_plate_color,
                                'vehicle_model_color' => $reg->vehicle_model_color,
                                'origin_city_color' => $reg->origin_city_color,
                                'destination_city_color' => $reg->destination_city_color,
                                'deadline_withdraw_color' => $reg->deadline_withdraw_color,
                                'deadline_delivery_color' => $reg->deadline_delivery_color,
                            ],
                        ] : null,
                        'access_key' => $doc->access_key,
                        'protocol' => $doc->protocol,
                        'error_message' => $doc->error_message ?? $doc->fiscal_status_message,
                        'can_remove' => $draftRemover->canRemove($doc),
                    ];
                })->values(),
                'can' => [
                    'approve' => $cteEmissionBatch->status === CteEmissionBatchStatusEnum::DRAFT && $partyReady,
                    'add_registers' => in_array($cteEmissionBatch->status, [
                        CteEmissionBatchStatusEnum::DRAFT,
                        CteEmissionBatchStatusEnum::COMPLETED,
                        CteEmissionBatchStatusEnum::COMPLETED_WITH_ERRORS,
                    ], true),
                    'delete' => $batchDeleter->canDelete($cteEmissionBatch),
                ],
            ],
            'companies' => Company::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'cnpj', 'city', 'state', 'ibge_code'])
                ->values(),
        ]);
    }

    public function approve(
        Request $request,
        CteEmissionBatch $cteEmissionBatch,
        ApproveCteEmissionBatch $approver,
    ): RedirectResponse {
        try {
            $approver->handle($cteEmissionBatch, $request->user());

            return back()->with('success', 'Lote aprovado e CT-es enfileirados para emissão.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function resolveParty(
        Request $request,
        CteEmissionBatch $cteEmissionBatch,
        CteDocument $cteDocument,
        SaveCteFiscalAlias $saver,
    ): RedirectResponse {
        $validated = $request->validate([
            'role' => ['required', 'in:sender,destination'],
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
        ]);

        try {
            $saver->handle(
                $cteEmissionBatch,
                $cteDocument,
                $validated['role'],
                (int) $validated['company_id'],
                isset($validated['city_id']) ? (int) $validated['city_id'] : null,
                $request->user(),
            );

            return back()->with('success', 'Alias fiscal salvo e parte conciliada.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function removeDocument(
        CteEmissionBatch $cteEmissionBatch,
        CteDocument $cteDocument,
        RemoveDraftCteDocument $remover,
    ): RedirectResponse {
        if ($cteDocument->cte_emission_batch_id !== $cteEmissionBatch->id) {
            return back()->with('error', 'Este documento não pertence a este lote.');
        }

        try {
            $remover->handle($cteDocument);

            return back()->with('success', 'Registro retirado do lote.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function searchEligibleRegisters(Request $request, CteEmissionBatch $cteEmissionBatch): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));

        $registers = Register::query()
            ->whereDoesntHave('cteDocuments', fn (Builder $query): Builder => $query->whereIn('status', [
                CteDocumentStatusEnum::DRAFT->value,
                CteDocumentStatusEnum::QUEUED->value,
                CteDocumentStatusEnum::CLAIMED->value,
                CteDocumentStatusEnum::FILLING->value,
                CteDocumentStatusEnum::VALIDATING->value,
                CteDocumentStatusEnum::READY_TO_AUTHORIZE->value,
                CteDocumentStatusEnum::AUTHORIZING->value,
                CteDocumentStatusEnum::WAITING_FOR_XML->value,
                CteDocumentStatusEnum::RECONCILIATION_REQUIRED->value,
                CteDocumentStatusEnum::AUTHORIZED->value,
            ]))
            ->whereDoesntHave('cteDocuments', fn (Builder $query): Builder => $query
                ->where('status', CteDocumentStatusEnum::FAILED_BEFORE_AUTHORIZATION->value)
                ->where(fn (Builder $q): Builder => $q->whereNotNull('access_key')->orWhereNotNull('payload_xml'))
                ->where(fn (Builder $q): Builder => $q->whereNull('fiscal_status')
                    ->orWhere('fiscal_status', '!=', FiscalDocumentStatusEnum::CANCELLED->value))
                ->where(fn (Builder $q): Builder => $q->whereNull('fiscal_status_code')->orWhere('fiscal_status_code', '!=', '101')))
            ->whereDoesntHave('cteDocuments.batch', fn (Builder $query): Builder => $query->whereKey($cteEmissionBatch->id))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->whereLike('vehicle_plate', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('vehicle_id', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('vehicle_model', "%{$search}%", caseSensitive: false);

                    if (ctype_digit($search)) {
                        $nested->orWhereKey((int) $search);
                    }
                });
            })
            ->orderByDesc('id')
            ->limit(30)
            ->get(['id', 'vehicle_plate', 'vehicle_id', 'vehicle_model', 'origin_city', 'destination_city']);

        return response()->json([
            'items' => $registers->map(static fn (Register $r): array => [
                'id' => $r->id,
                'label' => "#{$r->id} · {$r->vehicle_plate} · {$r->vehicle_id}",
                'sublabel' => trim("{$r->vehicle_model} · {$r->origin_city} → {$r->destination_city}"),
            ])->values(),
        ]);
    }

    public function addRegisters(
        Request $request,
        CteEmissionBatch $cteEmissionBatch,
        CreateCteEmissionBatch $creator,
    ): RedirectResponse {
        $validated = $request->validate([
            'register_ids' => ['required', 'array', 'min:1'],
            'register_ids.*' => ['integer', 'distinct', 'exists:registers,id'],
        ]);

        try {
            $registers = Register::query()->whereIn('id', $validated['register_ids'])->get();
            $creator->addRegistersToBatch($cteEmissionBatch, $registers);

            return back()->with('success', 'Registros incluídos no lote em rascunho para revisão.');
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->implode(' '));
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function destroy(CteEmissionBatch $cteEmissionBatch, DeleteDraftCteEmissionBatch $deleter): RedirectResponse
    {
        try {
            $deleter->handle($cteEmissionBatch);

            return redirect()->route('app.fiscal.batches.index')->with('success', 'Lote excluído.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    private function statusTone(CteEmissionBatchStatusEnum $status): string
    {
        return match ($status) {
            CteEmissionBatchStatusEnum::COMPLETED => 'good',
            CteEmissionBatchStatusEnum::APPROVED, CteEmissionBatchStatusEnum::PROCESSING => 'processing',
            CteEmissionBatchStatusEnum::COMPLETED_WITH_ERRORS, CteEmissionBatchStatusEnum::CANCELLED => 'bad',
            CteEmissionBatchStatusEnum::DRAFT => 'neutral',
        };
    }
}
