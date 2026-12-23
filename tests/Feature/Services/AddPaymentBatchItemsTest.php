<?php

namespace Tests\Feature\Services;

use App\Enums\CteDocumentStatusEnum;
use App\Enums\PaymentBatchStatusEnum;
use App\Enums\RegisterStatusEnum;
use App\Models\CteDocument;
use App\Models\PaymentBatch;
use App\Models\PaymentBatchItem;
use App\Models\Register;
use App\Services\Payments\AddPaymentBatchItems;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AddPaymentBatchItemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_adds_eligible_delivered_registers_with_authorized_cte_and_recalculates_total(): void
    {
        $batch = PaymentBatch::factory()->create([
            'status' => PaymentBatchStatusEnum::PENDING,
            'total_amount' => '200.00',
        ]);
        $existingRegister = Register::factory()->create([
            'status' => RegisterStatusEnum::DELIVERED,
            'value' => '200.00',
        ]);
        PaymentBatchItem::factory()->create([
            'payment_batch_id' => $batch->id,
            'register_id' => $existingRegister->id,
            'amount' => '200.00',
        ]);

        $first = Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::DELIVERED,
            'vehicle_plate' => 'ABC1D23',
            'value' => '350.50',
            'delivery_confirmed_at' => CarbonImmutable::parse('2026-08-18 14:00:00', 'UTC'),
            'payment_deferred_at' => CarbonImmutable::parse('2026-08-19 10:00:00', 'UTC'),
        ]);
        CteDocument::factory()->authorized()->create([
            'register_id' => $first->id,
            'cte_number' => '4501',
        ]);

        $second = Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::DELIVERED,
            'vehicle_plate' => 'XYZ9K88',
            'value' => '149.50',
            'delivery_confirmed_at' => null,
        ]);
        CteDocument::factory()->authorized()->create([
            'register_id' => $second->id,
            'cte_number' => '4502',
        ]);

        $updated = app(AddPaymentBatchItems::class)->handle($batch, [$first->id, $second->id]);

        $this->assertSame('700.00', $updated->total_amount);
        $this->assertSame(3, $updated->items()->count());

        $this->assertDatabaseHas('payment_batch_items', [
            'payment_batch_id' => $batch->id,
            'register_id' => $first->id,
            'vehicle_plate' => 'ABC1D23',
            'amount' => '350.50',
            'cte_number' => '4501',
        ]);
        $this->assertDatabaseHas('payment_batch_items', [
            'payment_batch_id' => $batch->id,
            'register_id' => $second->id,
            'vehicle_plate' => 'XYZ9K88',
            'amount' => '149.50',
            'cte_number' => '4502',
        ]);

        $this->assertNull($first->refresh()->payment_deferred_at);
        $this->assertNotNull(PaymentBatchItem::query()->where('register_id', $second->id)->first()?->delivery_confirmed_at);
    }

    public function test_it_rejects_adding_items_to_a_confirmed_batch(): void
    {
        $batch = PaymentBatch::factory()->create(['status' => PaymentBatchStatusEnum::CONFIRMED]);
        $register = $this->createEligibleRegister('AAA1B23', '5001');

        $this->expectException(ValidationException::class);

        app(AddPaymentBatchItems::class)->handle($batch, [$register->id]);
    }

    public function test_it_rejects_register_that_is_not_delivered(): void
    {
        $batch = PaymentBatch::factory()->create(['status' => PaymentBatchStatusEnum::PENDING]);
        $register = Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::INVOICED,
        ]);
        CteDocument::factory()->authorized()->create([
            'register_id' => $register->id,
            'cte_number' => '5002',
        ]);

        $this->expectException(ValidationException::class);

        app(AddPaymentBatchItems::class)->handle($batch, [$register->id]);
    }

    public function test_it_rejects_register_without_authorized_cte(): void
    {
        $batch = PaymentBatch::factory()->create(['status' => PaymentBatchStatusEnum::PENDING]);
        $register = Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::DELIVERED,
        ]);
        CteDocument::factory()->create([
            'register_id' => $register->id,
            'status' => CteDocumentStatusEnum::DRAFT,
            'cte_number' => null,
        ]);

        $this->expectException(ValidationException::class);

        app(AddPaymentBatchItems::class)->handle($batch, [$register->id]);
    }

    public function test_it_rejects_non_copart_register(): void
    {
        $batch = PaymentBatch::factory()->create(['status' => PaymentBatchStatusEnum::PENDING]);
        $register = Register::factory()->create([
            'company' => 'millan',
            'status' => RegisterStatusEnum::DELIVERED,
        ]);
        CteDocument::factory()->authorized()->create([
            'register_id' => $register->id,
            'cte_number' => '5003',
        ]);

        $this->expectException(ValidationException::class);

        app(AddPaymentBatchItems::class)->handle($batch, [$register->id]);
    }

    public function test_it_rejects_register_already_linked_to_another_batch(): void
    {
        $otherBatch = PaymentBatch::factory()->create([
            'status' => PaymentBatchStatusEnum::PENDING,
            'window_start' => '2026-08-04',
            'window_end' => '2026-08-10',
        ]);
        $targetBatch = PaymentBatch::factory()->create([
            'status' => PaymentBatchStatusEnum::PENDING,
            'window_start' => '2026-08-11',
            'window_end' => '2026-08-17',
        ]);
        $register = $this->createEligibleRegister('BBB2C34', '5004');
        PaymentBatchItem::factory()->create([
            'payment_batch_id' => $otherBatch->id,
            'register_id' => $register->id,
        ]);

        $this->expectException(ValidationException::class);

        app(AddPaymentBatchItems::class)->handle($targetBatch, [$register->id]);
    }

    public function test_it_rejects_empty_or_duplicate_register_ids(): void
    {
        $batch = PaymentBatch::factory()->create(['status' => PaymentBatchStatusEnum::PENDING]);
        $register = $this->createEligibleRegister('CCC3D45', '5005');

        try {
            app(AddPaymentBatchItems::class)->handle($batch, []);
            $this->fail('Expected ValidationException for empty array.');
        } catch (ValidationException) {
            // expected
        }

        $this->expectException(ValidationException::class);

        app(AddPaymentBatchItems::class)->handle($batch, [$register->id, $register->id]);
    }

    private function createEligibleRegister(string $plate, string $cteNumber): Register
    {
        $register = Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::DELIVERED,
            'vehicle_plate' => $plate,
            'delivery_confirmed_at' => now(),
        ]);
        CteDocument::factory()->authorized()->create([
            'register_id' => $register->id,
            'cte_number' => $cteNumber,
        ]);

        return $register;
    }
}
