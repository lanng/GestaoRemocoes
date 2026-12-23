<?php

namespace App\Http\Controllers\App\Financial;

use App\Enums\PaymentBatchStatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Financial\AddPaymentBatchItemsRequest;
use App\Models\PaymentBatch;
use App\Models\PaymentBatchItem;
use App\Models\Register;
use App\Services\Payments\AddPaymentBatchItems;
use App\Services\Payments\ConfirmPaymentBatch;
use App\Services\Payments\GeneratePendingPaymentBatches;
use App\Services\Payments\RemovePaymentBatchItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PaymentBatchController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');

        $query = PaymentBatch::query()
            ->withCount('items')
            ->latest('window_end')
            ->latest('id');

        if ($status !== '' && PaymentBatchStatusEnum::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $batches = $query->paginate(15)->withQueryString()->through(
            fn (PaymentBatch $batch): array => [
                'id' => $batch->id,
                'window_start' => $batch->window_start?->format('d/m/Y'),
                'window_end' => $batch->window_end?->format('d/m/Y'),
                'status' => $batch->status->value,
                'status_label' => $batch->status->label(),
                'status_tone' => $batch->status === PaymentBatchStatusEnum::CONFIRMED ? 'good' : 'warn',
                'total_amount' => (float) $batch->total_amount,
                'items_count' => (int) $batch->items_count,
                'generated_at' => $batch->generated_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'can_confirm' => $batch->status === PaymentBatchStatusEnum::PENDING,
            ],
        );

        return Inertia::render('Financial/PaymentBatches/Index', [
            'batches' => $batches,
            'filters' => [
                'status' => $status,
            ],
            'kpis' => [
                'total' => PaymentBatch::query()->count(),
                'pending' => PaymentBatch::query()->where('status', PaymentBatchStatusEnum::PENDING->value)->count(),
                'paid' => PaymentBatch::query()->where('status', PaymentBatchStatusEnum::CONFIRMED->value)->count(),
                'pending_amount' => (float) PaymentBatch::query()
                    ->where('status', PaymentBatchStatusEnum::PENDING->value)
                    ->sum('total_amount'),
            ],
        ]);
    }

    public function show(PaymentBatch $paymentBatch): Response
    {
        $paymentBatch->load(['items.register', 'confirmer']);

        return Inertia::render('Financial/PaymentBatches/Show', [
            'batch' => [
                'id' => $paymentBatch->id,
                'window_start' => $paymentBatch->window_start?->format('d/m/Y'),
                'window_end' => $paymentBatch->window_end?->format('d/m/Y'),
                'status' => $paymentBatch->status->value,
                'status_label' => $paymentBatch->status->label(),
                'status_tone' => $paymentBatch->status === PaymentBatchStatusEnum::CONFIRMED ? 'good' : 'warn',
                'total_amount' => (float) $paymentBatch->total_amount,
                'generated_at' => $paymentBatch->generated_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'confirmed_at' => $paymentBatch->confirmed_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'confirmed_by' => $paymentBatch->confirmer?->name,
                'outlook_sync_error' => $paymentBatch->outlook_sync_error,
                'can_confirm' => $paymentBatch->status === PaymentBatchStatusEnum::PENDING,
                'can_add_items' => $paymentBatch->status === PaymentBatchStatusEnum::PENDING,
                'items' => $paymentBatch->items->map(static fn (PaymentBatchItem $item): array => [
                    'id' => $item->id,
                    'register_id' => $item->register_id,
                    'vehicle_plate' => $item->vehicle_plate,
                    'amount' => (float) $item->amount,
                    'cte_number' => $item->cte_number,
                    'delivery_confirmed_at' => $item->delivery_confirmed_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                    'can_remove' => $paymentBatch->status === PaymentBatchStatusEnum::PENDING,
                ])->values(),
            ],
        ]);
    }

    public function generatePending(GeneratePendingPaymentBatches $generator): RedirectResponse
    {
        try {
            $result = $generator->handle('manual');
            $created = (int) ($result['created'] ?? 0);

            return back()->with('success', "Geração concluída: {$created} lote(s) criado(s).");
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function confirm(Request $request, PaymentBatch $paymentBatch, ConfirmPaymentBatch $confirmer): RedirectResponse
    {
        try {
            $confirmer->handle($paymentBatch, $request->user());

            return back()->with('success', "Lote de pagamento #{$paymentBatch->id} confirmado com sucesso.");
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function removeItem(
        PaymentBatch $paymentBatch,
        PaymentBatchItem $item,
        RemovePaymentBatchItem $remover,
    ): RedirectResponse {
        if ((int) $item->payment_batch_id !== (int) $paymentBatch->id) {
            abort(404);
        }

        try {
            $remover->handle($item);

            return back()->with('success', 'Item retirado do lote. O registro entrará na próxima geração.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function searchEligibleRegisters(
        Request $request,
        PaymentBatch $paymentBatch,
        AddPaymentBatchItems $adder,
    ): JsonResponse {
        if ($paymentBatch->status !== PaymentBatchStatusEnum::PENDING) {
            return response()->json(['items' => []]);
        }

        $search = trim((string) $request->query('q', ''));

        $registers = $adder->eligibleRegistersQuery($search)
            ->orderByDesc('delivery_confirmed_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return response()->json([
            'items' => $registers->map(static fn (Register $register): array => [
                'id' => $register->id,
                'vehicle_plate' => $register->vehicle_plate,
                'vehicle_id' => $register->vehicle_id,
                'cte_number' => $register->latestAuthorizedCteDocument?->cte_number,
                'amount' => (float) ($register->value ?? 0),
                'delivery_confirmed_at' => $register->delivery_confirmed_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'label' => trim("{$register->vehicle_plate} · CT-e {$register->latestAuthorizedCteDocument?->cte_number}"),
                'sublabel' => trim("#{$register->id} · {$register->vehicle_model} · {$register->origin_city} → {$register->destination_city}"),
            ])->values(),
        ]);
    }

    public function addItems(
        AddPaymentBatchItemsRequest $request,
        PaymentBatch $paymentBatch,
        AddPaymentBatchItems $adder,
    ): RedirectResponse {
        try {
            $registerIds = $request->validated('register_ids');
            $adder->handle($paymentBatch, $registerIds);
            $count = count($registerIds);

            return back()->with('success', "{$count} placa(s) adicionada(s) ao lote.");
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->implode(' '));
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }
}
