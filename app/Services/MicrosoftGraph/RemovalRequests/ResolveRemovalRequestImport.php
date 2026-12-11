<?php

namespace App\Services\MicrosoftGraph\RemovalRequests;

use App\Enums\CompanyEnum;
use App\Enums\RegisterStatusEnum;
use App\Models\IntegrationInboxItem;
use App\Models\Register;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class ResolveRemovalRequestImport
{
    private const EDITABLE_FIELDS = [
        'vehicle_model',
        'origin_city',
        'destination_city',
        'deadline_withdraw',
        'deadline_delivery',
        'value',
        'insurance',
        'fipe_value',
        'payment_code',
        'notes',
    ];

    public function __construct(
        private readonly RemovalRequestPdfStorage $storage,
        private readonly RemovalRequestNormalizer $normalizer,
    ) {}

    /**
     * @param  list<string>  $selectedFields
     */
    public function apply(
        IntegrationInboxItem $item,
        User $user,
        array $selectedFields,
        bool $replacePdf,
    ): IntegrationInboxItem {
        $oldPdfPath = null;
        $candidatePath = null;
        $pdfWasReplaced = false;
        $item = DB::transaction(function () use ($item, $user, $selectedFields, $replacePdf, &$oldPdfPath, &$candidatePath, &$pdfWasReplaced): IntegrationInboxItem {
            $lockedItem = IntegrationInboxItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($lockedItem->message_type !== 'removal_request' || $lockedItem->status !== 'pending') {
                throw new DomainException('Somente importações pendentes podem ser revisadas.');
            }

            $register = Register::query()->lockForUpdate()->findOrFail($lockedItem->register_id);
            $proposedChanges = is_array($lockedItem->proposed_changes) ? $lockedItem->proposed_changes : [];
            $selectedFields = array_values(array_intersect($selectedFields, array_keys($proposedChanges), self::EDITABLE_FIELDS));

            if ($selectedFields === [] && ! $replacePdf) {
                throw new DomainException('Selecione pelo menos uma alteração ou o PDF candidato.');
            }

            $attributes = $register->only(self::EDITABLE_FIELDS);
            $candidatePath = $lockedItem->candidate_pdf_path;

            foreach ($selectedFields as $field) {
                $attributes[$field] = $this->valueFromProposal($field, $proposedChanges[$field]['proposed'] ?? null);
            }

            $this->validateAttributes($attributes);

            if ($replacePdf) {
                if ($candidatePath === null || $lockedItem->candidate_pdf_sha256 === null) {
                    throw new DomainException('Não existe PDF candidato para substituir.');
                }

                $oldPdfPath = $register->pdf_path;
                $attributes['pdf_path'] = $candidatePath;
                $attributes['pdf_sha256'] = $lockedItem->candidate_pdf_sha256;
                $pdfWasReplaced = true;
            }

            $register->forceFill($attributes)->save();

            $lockedItem->forceFill([
                'status' => 'processed',
                'failure_reason' => null,
                'proposed_changes' => null,
                'alerts' => null,
                'candidate_pdf_path' => null,
                'candidate_pdf_sha256' => null,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
            ])->save();

            return $lockedItem->refresh();
        });

        if ($candidatePath !== null) {
            $this->deleteAfterResolution(
                $item,
                $pdfWasReplaced && $oldPdfPath !== null && $oldPdfPath !== $candidatePath
                    ? $oldPdfPath
                    : $candidatePath,
            );
        }

        return $item->refresh();
    }

    public function reject(IntegrationInboxItem $item, User $user, string $reason): IntegrationInboxItem
    {
        $candidatePath = DB::transaction(function () use ($item, $user, $reason): ?string {
            $lockedItem = IntegrationInboxItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($lockedItem->message_type !== 'removal_request' || ! in_array($lockedItem->status, ['pending', 'alert'], true)) {
                throw new DomainException('Somente importações abertas podem ser rejeitadas.');
            }

            $candidatePath = $lockedItem->candidate_pdf_path;
            $lockedItem->forceFill([
                'status' => 'rejected',
                'failure_reason' => trim($reason),
                'candidate_pdf_path' => null,
                'candidate_pdf_sha256' => null,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
            ])->save();

            return $candidatePath;
        });

        if ($candidatePath !== null) {
            $this->deleteAfterResolution($item, $candidatePath);
        }

        return $item->refresh();
    }

    public function acknowledge(IntegrationInboxItem $item, User $user): IntegrationInboxItem
    {
        $candidatePath = DB::transaction(function () use ($item, $user): ?string {
            $lockedItem = IntegrationInboxItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($lockedItem->message_type !== 'removal_request'
                || ! in_array($lockedItem->status, ['alert', 'pending'], true)
                || $lockedItem->resolved_at !== null) {
                throw new DomainException('Somente alertas ou pendências abertas de importação podem ser reconhecidos.');
            }

            $candidatePath = $lockedItem->candidate_pdf_path;

            $lockedItem->forceFill([
                'status' => 'processed',
                'candidate_pdf_path' => null,
                'candidate_pdf_sha256' => null,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
                'acknowledged_by' => $lockedItem->acknowledged_by ?? $user->id,
                'acknowledged_at' => $lockedItem->acknowledged_at ?? now(),
            ])->save();

            return $candidatePath;
        });

        if ($candidatePath !== null) {
            $this->deleteAfterResolution($item, $candidatePath);
        }

        return $item->refresh();
    }

    /** @return array<string, mixed> */
    public function prefillData(IntegrationInboxItem $item): array
    {
        $data = is_array($item->extracted_data) ? $item->extracted_data : [];
        $subject = is_array($data['subject'] ?? null) ? $data['subject'] : [];
        $body = is_array($data['body'] ?? null) ? $data['body'] : [];
        $pdf = is_array($data['pdf'] ?? null) ? $data['pdf'] : [];

        $destinationCity = $body['destination_city'] ?? $pdf['destination_city'] ?? null;

        if (is_string($destinationCity)) {
            $destinationCity = preg_replace('/\s+-\s+[A-Z]{2}\s*$/iu', '', $destinationCity) ?: $destinationCity;
        }

        $phones = is_array($pdf['origin_phones'] ?? null)
            ? array_values(array_filter(array_map(
                fn (mixed $phone): ?string => is_scalar($phone) ? $this->normalizer->text((string) $phone) : null,
                $pdf['origin_phones'],
            )))
            : [];

        return [
            'vehicle_id' => $this->normalizer->identifier($body['vehicle_id'] ?? $pdf['vehicle_id'] ?? $subject['vehicle_id'] ?? $item->extracted_vehicle_id),
            'vehicle_plate' => $this->normalizer->plate($pdf['vehicle_plate'] ?? $subject['vehicle_plate'] ?? $item->extracted_vehicle_plate),
            'vehicle_model' => $this->normalizer->text($pdf['vehicle_model'] ?? null),
            'origin_city' => $this->normalizer->text($pdf['origin_city'] ?? null),
            'destination_city' => $this->normalizer->text(is_string($destinationCity) ? $destinationCity : null),
            'deadline_withdraw' => $this->normalizer->date($body['deadline_withdraw'] ?? $pdf['deadline_withdraw'] ?? null),
            'deadline_delivery' => $this->normalizer->date($body['deadline_delivery'] ?? $pdf['deadline_delivery'] ?? null),
            'value' => $this->normalizer->decimal($body['value'] ?? null),
            'insurance' => $this->normalizer->insurance($subject['insurance'] ?? $body['insurance'] ?? $pdf['insurance'] ?? null),
            'fipe_value' => $this->normalizer->decimal($body['fipe_value'] ?? null),
            'payment_code' => $this->normalizer->identifier($body['payment_code'] ?? null),
            'notes' => $phones === [] ? null : 'Telefones Origem: '.implode(' / ', $phones),
        ];
    }

    /** @param array<string, mixed> $input */
    public function createFromPending(
        IntegrationInboxItem $item,
        User $user,
        array $input,
    ): IntegrationInboxItem {
        return DB::transaction(function () use ($item, $user, $input): IntegrationInboxItem {
            $lockedItem = IntegrationInboxItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($lockedItem->message_type !== 'removal_request'
                || $lockedItem->status !== 'pending'
                || $lockedItem->register_id !== null) {
                throw new DomainException('Somente importações pendentes sem registro associado podem ser concluídas manualmente.');
            }

            $attributes = [
                'vehicle_id' => $this->normalizer->identifier(is_scalar($input['vehicle_id'] ?? null) ? (string) $input['vehicle_id'] : null),
                'vehicle_plate' => $this->normalizer->plate(is_scalar($input['vehicle_plate'] ?? null) ? (string) $input['vehicle_plate'] : null),
                'vehicle_model' => $this->normalizer->text(is_scalar($input['vehicle_model'] ?? null) ? (string) $input['vehicle_model'] : null),
                'origin_city' => $this->normalizer->text(is_scalar($input['origin_city'] ?? null) ? (string) $input['origin_city'] : null),
                'destination_city' => $this->normalizer->text(is_scalar($input['destination_city'] ?? null) ? (string) $input['destination_city'] : null),
                'deadline_withdraw' => $this->valueFromProposal('deadline_withdraw', $input['deadline_withdraw'] ?? null),
                'deadline_delivery' => $this->valueFromProposal('deadline_delivery', $input['deadline_delivery'] ?? null),
                'value' => $this->normalizer->decimal(is_scalar($input['value'] ?? null) ? (string) $input['value'] : null),
                'insurance' => $this->normalizer->insurance(is_scalar($input['insurance'] ?? null) ? (string) $input['insurance'] : null),
                'fipe_value' => $this->normalizer->decimal(is_scalar($input['fipe_value'] ?? null) ? (string) $input['fipe_value'] : null),
                'payment_code' => $this->normalizer->identifier(is_scalar($input['payment_code'] ?? null) ? (string) $input['payment_code'] : null),
                'notes' => isset($input['notes']) && trim((string) $input['notes']) !== '' ? trim((string) $input['notes']) : null,
            ];

            $this->validateNewRegisterAttributes($attributes);

            $exists = Register::query()
                ->where('company', CompanyEnum::COPART->value)
                ->where('vehicle_id', $attributes['vehicle_id'])
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw new DomainException('Já existe um registro Copart cadastrado com este ID de veículo.');
            }

            $register = Register::query()->create([
                ...$attributes,
                'company' => CompanyEnum::COPART,
                'status' => RegisterStatusEnum::PENDING,
                'pdf_path' => $lockedItem->candidate_pdf_path,
                'pdf_sha256' => $lockedItem->candidate_pdf_sha256,
            ]);

            $lockedItem->forceFill([
                'status' => 'processed',
                'register_id' => $register->id,
                'candidate_pdf_path' => null,
                'candidate_pdf_sha256' => null,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
                'acknowledged_by' => $lockedItem->acknowledged_by ?? $user->id,
                'acknowledged_at' => $lockedItem->acknowledged_at ?? now(),
            ])->save();

            return $lockedItem->refresh();
        });
    }

    /** @param array<string, mixed> $attributes */
    private function validateNewRegisterAttributes(array $attributes): void
    {
        Validator::make($attributes, [
            'vehicle_id' => ['required', 'string', 'regex:/^\d{1,10}$/'],
            'vehicle_plate' => ['required', 'string', 'regex:/^[A-Z0-9]{7}$/'],
            'vehicle_model' => ['required', 'string', 'max:30'],
            'origin_city' => ['required', 'string', 'max:50'],
            'destination_city' => ['required', 'string', 'max:50'],
            'deadline_withdraw' => ['required', 'date'],
            'deadline_delivery' => ['required', 'date'],
            'value' => ['required', 'numeric', 'min:0', 'max:9999.99'],
            'fipe_value' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'insurance' => ['nullable', 'string'],
            'payment_code' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ])->validate();
    }

    /** @param array<string, mixed> $attributes */
    private function validateAttributes(array $attributes): void
    {
        Validator::make($attributes, [
            'vehicle_model' => ['required', 'string', 'max:30'],
            'origin_city' => ['required', 'string', 'max:50'],
            'destination_city' => ['required', 'string', 'max:50'],
            'deadline_withdraw' => ['required', 'date'],
            'deadline_delivery' => ['required', 'date'],
            'value' => ['required', 'numeric', 'min:0', 'max:9999.99'],
            'fipe_value' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'insurance' => ['nullable', 'string'],
            'payment_code' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ])->validate();
    }

    private function valueFromProposal(string $field, mixed $value): mixed
    {
        if (in_array($field, ['deadline_withdraw', 'deadline_delivery'], true) && is_string($value)) {
            return Carbon::parse($value)->toDateString();
        }

        return $value;
    }

    private function deleteAfterResolution(IntegrationInboxItem $item, string $path): void
    {
        try {
            $this->storage->delete($path);
        } catch (\Throwable $exception) {
            Log::error('Falha ao remover PDF após revisão de importação.', [
                'integration_inbox_item_id' => $item->id,
                'path' => $path,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
