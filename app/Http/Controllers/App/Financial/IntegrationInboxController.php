<?php

namespace App\Http\Controllers\App\Financial;

use App\Enums\RegisterStatusEnum;
use App\Filament\Support\IntegrationInboxItemPresentation;
use App\Http\Controllers\Controller;
use App\Models\IntegrationInboxItem;
use App\Models\Register;
use App\Services\MicrosoftGraph\AcknowledgeIntegrationAlert;
use App\Services\MicrosoftGraph\RemovalRequests\ResolveRemovalRequestImport;
use App\Services\MicrosoftGraph\RemovalRequests\RetryRemovalRequestImport;
use App\Services\MicrosoftGraph\ResolveCteErrorAnalysis;
use App\Services\MicrosoftGraph\ResolveIntegrationInboxItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class IntegrationInboxController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $messageType = (string) $request->query('message_type', '');
        $alertFilter = (string) $request->query('alert', '');
        $search = trim((string) $request->query('search', ''));

        $query = IntegrationInboxItem::query()
            ->with('register')
            ->latest('received_at')
            ->latest('id');

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($messageType !== '') {
            $query->where('message_type', $messageType);
        }

        if ($alertFilter === 'with') {
            $query->where(function (Builder $q): void {
                $q->whereNotNull('delivery_alert')->orWhereJsonLength('alerts', '>', 0);
            });
        } elseif ($alertFilter === 'without') {
            $query->whereNull('delivery_alert')
                ->where(function (Builder $q): void {
                    $q->whereNull('alerts')->orWhereJsonLength('alerts', 0);
                });
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->whereLike('extracted_vehicle_id', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('extracted_vehicle_plate', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('sender', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('subject', "%{$search}%", caseSensitive: false);
            });
        }

        $items = $query->paginate(25)->withQueryString()->through(
            fn (IntegrationInboxItem $item): array => $this->presentRow($item),
        );

        return Inertia::render('Financial/IntegrationInbox/Index', [
            'items' => $items,
            'filters' => [
                'status' => $status,
                'message_type' => $messageType,
                'alert' => $alertFilter,
                'search' => $search,
            ],
            'kpis' => [
                'total' => IntegrationInboxItem::query()->count(),
                'pending' => IntegrationInboxItem::query()->where('status', 'pending')->count(),
                'alert' => IntegrationInboxItem::query()->where('status', 'alert')->count(),
                'processed' => IntegrationInboxItem::query()->where('status', 'processed')->count(),
            ],
        ]);
    }

    public function show(
        IntegrationInboxItem $integrationInboxItem,
        ResolveRemovalRequestImport $removalResolver,
    ): Response {
        $integrationInboxItem->load(['register', 'resolver', 'acknowledger']);

        $matchingRegisters = $integrationInboxItem->message_type === 'checklist'
            ? $this->buildRegisterOptions($integrationInboxItem)
            : [];

        $canCompleteRemoval = $integrationInboxItem->isRemovalRequest()
            && $integrationInboxItem->status === 'pending'
            && $integrationInboxItem->register_id === null
            && $integrationInboxItem->proposed_changes === null;

        return Inertia::render('Financial/IntegrationInbox/Show', [
            'item' => [
                'id' => $integrationInboxItem->id,
                'status' => $integrationInboxItem->status,
                'status_label' => $integrationInboxItem->statusLabel(),
                'status_tone' => $this->statusTone($integrationInboxItem),
                'message_type' => $integrationInboxItem->message_type,
                'message_type_label' => $integrationInboxItem->messageTypeLabel(),
                'source' => $integrationInboxItem->source,
                'external_id' => $integrationInboxItem->external_id,
                'sender' => $integrationInboxItem->sender,
                'subject' => $integrationInboxItem->subject,
                'received_at' => $integrationInboxItem->received_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'extracted_vehicle_id' => $integrationInboxItem->extracted_vehicle_id,
                'extracted_vehicle_plate' => $integrationInboxItem->extracted_vehicle_plate,
                'register_id' => $integrationInboxItem->register_id,
                'register_plate' => $integrationInboxItem->register?->vehicle_plate,
                'register_status' => $integrationInboxItem->register?->status?->value,
                'register_status_label' => $integrationInboxItem->register?->status?->labelPt(),
                'failure_reason_label' => $integrationInboxItem->failureReasonLabel(),
                'previous_register_status_label' => RegisterStatusEnum::tryFrom((string) $integrationInboxItem->previous_register_status)?->labelPt()
                    ?? $integrationInboxItem->previous_register_status,
                'delivery_alert' => $integrationInboxItem->delivery_alert,
                'delivery_alert_label' => $integrationInboxItem->deliveryAlertLabel(),
                'removal_alerts_label' => $integrationInboxItem->hasRemovalAlert()
                    ? implode(', ', $integrationInboxItem->removalAlertLabels())
                    : null,
                'cte_error' => $integrationInboxItem->isCteError() ? [
                    'cte_number' => $integrationInboxItem->extracted_data['cte_number'] ?? null,
                    'error_message' => $integrationInboxItem->extracted_data['error_message'] ?? null,
                    'can_review_analysis' => $integrationInboxItem->register_id !== null
                        && $integrationInboxItem->register?->status === RegisterStatusEnum::ANALYSIS,
                ] : null,
                'proposed_changes' => $integrationInboxItem->proposed_changes !== null
                    ? $integrationInboxItem->proposedChangesForDisplay()
                    : [],
                'candidate_pdf_url' => $integrationInboxItem->candidate_pdf_path
                    ? Storage::disk('s3')->url($integrationInboxItem->candidate_pdf_path)
                    : null,
                'authorized_cte_number_at_delivery' => $integrationInboxItem->authorized_cte_number_at_delivery,
                'resolver_name' => $integrationInboxItem->resolver?->name,
                'resolved_at' => $integrationInboxItem->resolved_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'acknowledger_name' => $integrationInboxItem->acknowledger?->name,
                'acknowledged_at' => $integrationInboxItem->acknowledged_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'matching_registers' => $matchingRegisters,
                'removal_prefill' => $canCompleteRemoval ? $removalResolver->prefillData($integrationInboxItem) : null,
                'can' => [
                    'conciliate_checklist' => $integrationInboxItem->message_type === 'checklist'
                        && $integrationInboxItem->acknowledged_at === null
                        && ($integrationInboxItem->status === 'pending' || $integrationInboxItem->delivery_alert !== null),
                    'dismiss_checklist' => $integrationInboxItem->message_type === 'checklist'
                        && $integrationInboxItem->status === 'pending'
                        && $integrationInboxItem->acknowledged_at === null,
                    'review_cte_error' => $integrationInboxItem->isCteError() && $integrationInboxItem->requiresAttention(),
                    'complete_removal' => $canCompleteRemoval,
                    'accept_removal' => $integrationInboxItem->isRemovalRequest()
                        && $integrationInboxItem->status === 'pending'
                        && $integrationInboxItem->register !== null
                        && ($integrationInboxItem->proposed_changes !== null || $integrationInboxItem->candidate_pdf_path !== null),
                    'retry_removal' => $integrationInboxItem->isRemovalRequest()
                        && (($integrationInboxItem->status === 'pending'
                            && in_array($integrationInboxItem->failure_reason, ['domain_error', 'processing_failed', 'graph_connection_missing'], true))
                            || ($integrationInboxItem->status === 'alert'
                                && in_array('consignor_letter_failed', $integrationInboxItem->alerts ?? [], true))),
                    'reject_removal' => $integrationInboxItem->isRemovalRequest() && $integrationInboxItem->requiresAttention(),
                    'acknowledge_removal' => $integrationInboxItem->isRemovalRequest() && $integrationInboxItem->requiresAttention(),
                ],
            ],
        ]);
    }

    public function searchRegisters(Request $request, IntegrationInboxItem $integrationInboxItem): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));

        return response()->json([
            'items' => $this->buildRegisterOptions($integrationInboxItem, $search),
        ]);
    }

    public function dismissChecklist(
        Request $request,
        IntegrationInboxItem $integrationInboxItem,
        AcknowledgeIntegrationAlert $acknowledger,
    ): RedirectResponse {
        try {
            $acknowledger->handle($integrationInboxItem, $request->user());

            return back()->with('success', 'Pendência descartada com sucesso.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function conciliateChecklist(
        Request $request,
        IntegrationInboxItem $integrationInboxItem,
        AcknowledgeIntegrationAlert $acknowledger,
        ResolveIntegrationInboxItem $resolver,
    ): RedirectResponse {
        try {
            $decision = $request->input('decision');

            if ($integrationInboxItem->status !== 'pending'
                || ($integrationInboxItem->delivery_alert !== null && ($integrationInboxItem->register === null || $decision === 'keep'))) {
                $acknowledger->handle($integrationInboxItem, $request->user());

                return back()->with('success', 'Ciência registrada com sucesso.');
            }

            $registerId = $integrationInboxItem->delivery_alert !== null
                ? $integrationInboxItem->register_id
                : $request->integer('register_id');

            $register = Register::query()->findOrFail($registerId);
            $resolver->handle($integrationInboxItem, $register, $request->user(), 'Baixa conciliada manualmente');

            return back()->with('success', 'Baixa de entrega conciliada com sucesso.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function reviewCteError(
        Request $request,
        IntegrationInboxItem $integrationInboxItem,
        ResolveCteErrorAnalysis $resolver,
    ): RedirectResponse {
        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['acknowledge', 'false_positive', 'manual_review'])],
        ]);

        try {
            $resolver->handle($integrationInboxItem, $request->user(), $validated['decision']);

            return back()->with('success', 'Revisão de erro no CT-e registrada.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function completeRemoval(
        Request $request,
        IntegrationInboxItem $integrationInboxItem,
        ResolveRemovalRequestImport $resolver,
    ): RedirectResponse {
        $validated = $request->validate([
            'vehicle_id' => ['required', 'string', 'max:10'],
            'vehicle_plate' => ['required', 'string', 'max:7'],
            'vehicle_model' => ['required', 'string', 'max:30'],
            'value' => ['required', 'numeric'],
            'origin_city' => ['required', 'string', 'max:50'],
            'destination_city' => ['required', 'string', 'max:50'],
            'deadline_withdraw' => ['required', 'date'],
            'deadline_delivery' => ['required', 'date'],
            'insurance' => ['nullable', 'string', 'max:255'],
            'fipe_value' => ['nullable', 'numeric'],
            'payment_code' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ]);

        try {
            $resolver->createFromPending($integrationInboxItem, $request->user(), $validated);

            return back()->with('success', 'Registro importado com sucesso.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function acceptRemoval(
        Request $request,
        IntegrationInboxItem $integrationInboxItem,
        ResolveRemovalRequestImport $resolver,
    ): RedirectResponse {
        try {
            $resolver->apply(
                $integrationInboxItem,
                $request->user(),
                array_map('strval', array_keys($integrationInboxItem->proposed_changes ?? [])),
                $integrationInboxItem->candidate_pdf_path !== null,
            );

            return back()->with('success', 'Importação aceita e aplicada ao registro.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function retryRemoval(
        IntegrationInboxItem $integrationInboxItem,
        RetryRemovalRequestImport $retrier,
    ): RedirectResponse {
        try {
            $retrier->handle($integrationInboxItem);

            return back()->with('success', 'Importação reenfileirada com sucesso.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function rejectRemoval(
        Request $request,
        IntegrationInboxItem $integrationInboxItem,
        ResolveRemovalRequestImport $resolver,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $resolver->reject($integrationInboxItem, $request->user(), $validated['reason']);

            return back()->with('success', 'Importação rejeitada.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function acknowledgeRemoval(
        Request $request,
        IntegrationInboxItem $integrationInboxItem,
        ResolveRemovalRequestImport $resolver,
    ): RedirectResponse {
        try {
            $resolver->acknowledge($integrationInboxItem, $request->user());

            return back()->with('success', 'Alerta / pendência reconhecido com sucesso.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    /**
     * @return list<array{value: int, label: string, sublabel: string}>
     */
    private function buildRegisterOptions(IntegrationInboxItem $item, string $search = ''): array
    {
        $exactIds = array_map('intval', array_keys(IntegrationInboxItemPresentation::matchingRegisterOptions($item)));

        $query = Register::query()->where('company', 'copart');

        if ($exactIds !== [] && $search === '') {
            $registers = (clone $query)->whereIn('id', $exactIds)->latest('id')->get();
        } else {
            $hasExtractedId = filled($item->extracted_vehicle_id);
            $hasExtractedPlate = filled($item->extracted_vehicle_plate);

            if ($hasExtractedId) {
                $query->where('vehicle_id', $item->extracted_vehicle_id);
            }

            if ($hasExtractedPlate) {
                $normalizedPlate = strtoupper(str_replace('-', '', (string) $item->extracted_vehicle_plate));
                $query->whereRaw("UPPER(REPLACE(vehicle_plate, '-', '')) = ?", [$normalizedPlate]);
            }

            if ($search !== '') {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->whereLike('vehicle_plate', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('vehicle_id', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('vehicle_model', "%{$search}%", caseSensitive: false);
                });
            }

            $registers = $query->latest('id')->limit(25)->get();

            if ($search === '' && ! $hasExtractedId && ! $hasExtractedPlate && preg_match('/\b(\d{5,10})\b/', (string) $item->subject, $matches) === 1) {
                $subjectMatches = Register::query()
                    ->where('company', 'copart')
                    ->where('vehicle_id', $matches[1])
                    ->latest('id')
                    ->get();

                if ($subjectMatches->isNotEmpty()) {
                    $registers = $subjectMatches->concat($registers)->unique('id')->take(25)->values();
                }
            }
        }

        return $registers->map(static fn (Register $register): array => [
            'value' => $register->id,
            'label' => "{$register->vehicle_id} · {$register->vehicle_plate}",
            'sublabel' => trim(implode(' · ', array_filter([
                $register->vehicle_model,
                trim(($register->origin_city ?? '').' → '.($register->destination_city ?? ''), ' →'),
                $register->status?->labelPt(),
            ]))),
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRow(IntegrationInboxItem $item): array
    {
        $occurrence = ($item->isCteError() ? $item->actionLabel() : null)
            ?? $item->deliveryAlertLabel()
            ?? ($item->hasRemovalAlert() ? implode(', ', $item->removalAlertLabels()) : null)
            ?? $item->failureReasonLabel();

        return [
            'id' => $item->id,
            'status' => $item->status,
            'status_label' => $item->statusLabel(),
            'status_tone' => $this->statusTone($item),
            'message_type' => $item->message_type,
            'message_type_label' => $item->messageTypeLabel(),
            'vehicle_id' => $item->extracted_vehicle_id,
            'vehicle_plate' => $item->extracted_vehicle_plate,
            'sender' => $item->sender,
            'subject' => $item->subject,
            'received_at' => $item->received_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'occurrence' => $occurrence,
            'register_id' => $item->register_id,
            'register_status' => $item->register?->status?->value,
            'delivery_alert' => $item->delivery_alert,
            'requires_attention' => $item->requiresAttention(),
            'can_conciliate_checklist' => $item->message_type === 'checklist'
                && $item->acknowledged_at === null
                && ($item->status === 'pending' || $item->delivery_alert !== null),
            'can_dismiss_checklist' => $item->message_type === 'checklist'
                && $item->status === 'pending'
                && $item->acknowledged_at === null,
        ];
    }

    private function statusTone(IntegrationInboxItem $item): string
    {
        return match ($item->status) {
            'processed' => 'good',
            'alert' => 'bad',
            'pending' => 'warn',
            default => 'neutral',
        };
    }
}
