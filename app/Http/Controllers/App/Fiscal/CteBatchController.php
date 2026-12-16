<?php

namespace App\Http\Controllers\App\Fiscal;

use App\Enums\CteEmissionBatchStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Company;
use App\Models\CteDocument;
use App\Models\CteEmissionBatch;
use App\Services\Cte\ApproveCteEmissionBatch;
use App\Services\Cte\CheckCteBatchParties;
use App\Services\Cte\DeleteDraftCteEmissionBatch;
use App\Services\Cte\SaveCteFiscalAlias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
                $builder->where('id', 'like', "%{$search}%")
                    ->orWhereHas('creator', fn ($u) => $u->where('name', 'like', "%{$search}%"));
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
    ): Response {
        $cteEmissionBatch->load(['creator', 'approver', 'documents.register', 'ciots', 'mdfeDocuments']);
        $partyReady = $partyChecker->isReady($cteEmissionBatch);
        $partySummary = $partyChecker->summary($cteEmissionBatch);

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
                'documents' => $cteEmissionBatch->documents->map(static fn (CteDocument $doc): array => [
                    'id' => $doc->id,
                    'cte_number' => $doc->cte_number,
                    'status' => $doc->status->value,
                    'status_label' => $doc->status->label(),
                    'plate' => $doc->register?->vehicle_plate ?? '—',
                    'register_id' => $doc->register_id,
                    'origin_city' => $doc->snapshot['origin_city'] ?? ($doc->snapshot['origin']['name'] ?? '—'),
                    'destination_city' => $doc->snapshot['destination_city'] ?? ($doc->snapshot['destination']['name'] ?? '—'),
                    'insurance' => $doc->snapshot['insurance'] ?? '—',
                    'access_key' => $doc->access_key,
                    'protocol' => $doc->protocol,
                    'error_message' => $doc->error_message ?? $doc->fiscal_status_message,
                ])->values(),
                'can' => [
                    'approve' => $cteEmissionBatch->status === CteEmissionBatchStatusEnum::DRAFT && $partyReady,
                    'delete' => $batchDeleter->canDelete($cteEmissionBatch),
                ],
            ],
            'companies' => Company::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'cnpj', 'city', 'state'])
                ->values(),
            'cities' => City::query()
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'ibge_code', 'name', 'state'])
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
