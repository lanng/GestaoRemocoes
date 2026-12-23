<?php

namespace App\Services\Payments;

use App\Enums\CompanyEnum;
use App\Enums\CteDocumentStatusEnum;
use App\Enums\PaymentBatchStatusEnum;
use App\Enums\RegisterStatusEnum;
use App\Models\PaymentBatch;
use App\Models\Register;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AddPaymentBatchItems
{
    /**
     * @return Builder<Register>
     */
    public function eligibleRegistersQuery(?string $search = null): Builder
    {
        $term = trim((string) $search);

        return Register::query()
            ->with('latestAuthorizedCteDocument')
            ->where('company', CompanyEnum::COPART->value)
            ->where('status', RegisterStatusEnum::DELIVERED->value)
            ->whereHas('cteDocuments', function (Builder $query): void {
                $query
                    ->where('status', CteDocumentStatusEnum::AUTHORIZED->value)
                    ->whereNotNull('cte_number');
            })
            ->whereDoesntHave('paymentBatchItems')
            ->when($term !== '', function (Builder $query) use ($term): void {
                $query->where(function (Builder $nested) use ($term): void {
                    $nested->whereLike('vehicle_plate', "%{$term}%", caseSensitive: false)
                        ->orWhereLike('vehicle_id', "%{$term}%", caseSensitive: false)
                        ->orWhereLike('vehicle_model', "%{$term}%", caseSensitive: false)
                        ->orWhereHas('cteDocuments', function (Builder $cteQuery) use ($term): void {
                            $cteQuery
                                ->where('status', CteDocumentStatusEnum::AUTHORIZED->value)
                                ->whereLike('cte_number', "%{$term}%", caseSensitive: false);
                        });

                    if (ctype_digit($term)) {
                        $nested->orWhereKey((int) $term);
                    }
                });
            });
    }

    /**
     * @param  array<int, int|string>  $registerIds
     */
    public function handle(PaymentBatch $batch, array $registerIds): PaymentBatch
    {
        $ids = $this->normalizeIds($registerIds);

        return DB::transaction(function () use ($batch, $ids): PaymentBatch {
            $lockedBatch = PaymentBatch::query()
                ->lockForUpdate()
                ->findOrFail($batch->id);

            if ($lockedBatch->status !== PaymentBatchStatusEnum::PENDING) {
                throw ValidationException::withMessages([
                    'batch' => 'Somente lotes pendentes podem receber novas placas.',
                ]);
            }

            $registers = Register::query()
                ->with('latestAuthorizedCteDocument')
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($registers->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'register_ids' => 'Um ou mais registros selecionados não foram encontrados.',
                ]);
            }

            foreach ($registers as $register) {
                $this->assertRegisterEligible($register);
            }

            foreach ($registers as $register) {
                $lockedBatch->items()->create([
                    'register_id' => $register->id,
                    'vehicle_plate' => $register->vehicle_plate,
                    'amount' => $register->value ?? 0,
                    'cte_number' => $register->latestAuthorizedCteDocument?->cte_number,
                    'delivery_confirmed_at' => $register->delivery_confirmed_at ?? now(),
                ]);

                if ($register->payment_deferred_at !== null) {
                    $register->update(['payment_deferred_at' => null]);
                }
            }

            $lockedBatch->update([
                'total_amount' => $lockedBatch->items()->sum('amount'),
            ]);

            return $lockedBatch->refresh();
        });
    }

    /**
     * @param  array<int, int|string>  $registerIds
     * @return list<int>
     */
    private function normalizeIds(array $registerIds): array
    {
        if ($registerIds === []) {
            throw ValidationException::withMessages([
                'register_ids' => 'Selecione ao menos uma placa para adicionar ao lote.',
            ]);
        }

        $normalized = [];

        foreach ($registerIds as $id) {
            if ((! is_int($id) && ! is_string($id))
                || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw ValidationException::withMessages([
                    'register_ids' => 'Os registros informados são inválidos.',
                ]);
            }

            $normalized[] = (int) $id;
        }

        if (count($normalized) !== count(array_unique($normalized))) {
            throw ValidationException::withMessages([
                'register_ids' => 'Selecione placas sem duplicação.',
            ]);
        }

        return $normalized;
    }

    private function assertRegisterEligible(Register $register): void
    {
        if ($register->company !== CompanyEnum::COPART) {
            throw ValidationException::withMessages([
                'register_ids' => "A placa {$register->vehicle_plate} não pertence à Copart.",
            ]);
        }

        if ($register->status !== RegisterStatusEnum::DELIVERED) {
            throw ValidationException::withMessages([
                'register_ids' => "A placa {$register->vehicle_plate} precisa estar com status Entregue.",
            ]);
        }

        if ($register->latestAuthorizedCteDocument === null) {
            throw ValidationException::withMessages([
                'register_ids' => "A placa {$register->vehicle_plate} não possui CT-e autorizado emitido.",
            ]);
        }

        if ($register->paymentBatchItems()->exists()) {
            throw ValidationException::withMessages([
                'register_ids' => "A placa {$register->vehicle_plate} já está vinculada a um lote de pagamento.",
            ]);
        }
    }
}
