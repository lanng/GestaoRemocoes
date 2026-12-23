<?php

namespace Tests\Feature\App\Financial;

use App\Enums\PaymentBatchStatusEnum;
use App\Enums\RegisterStatusEnum;
use App\Models\CteDocument;
use App\Models\IntegrationInboxItem;
use App\Models\PaymentBatch;
use App\Models\PaymentBatchItem;
use App\Models\Register;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinancialPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_view_payment_batches_index_and_show(): void
    {
        $user = User::factory()->create();
        $batch = PaymentBatch::query()->create([
            'window_start' => '2026-12-01',
            'window_end' => '2026-12-15',
            'status' => PaymentBatchStatusEnum::PENDING,
            'total_amount' => 4500.00,
            'generated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('app.financial.payment-batches.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Financial/PaymentBatches/Index')
                ->has('batches.data', 1)
            );

        $this->actingAs($user)
            ->get(route('app.financial.payment-batches.show', $batch))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Financial/PaymentBatches/Show')
                ->where('batch.id', $batch->id)
                ->where('batch.can_add_items', true)
            );
    }

    public function test_authenticated_user_can_search_and_add_eligible_plates_to_pending_payment_batch(): void
    {
        $user = User::factory()->create();
        $batch = PaymentBatch::factory()->create([
            'status' => PaymentBatchStatusEnum::PENDING,
            'total_amount' => '100.00',
        ]);
        $alreadyInBatch = Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::DELIVERED,
            'vehicle_plate' => 'INB1A11',
            'value' => '100.00',
        ]);
        CteDocument::factory()->authorized()->create([
            'register_id' => $alreadyInBatch->id,
            'cte_number' => '7001',
        ]);
        PaymentBatchItem::factory()->create([
            'payment_batch_id' => $batch->id,
            'register_id' => $alreadyInBatch->id,
            'amount' => '100.00',
        ]);

        $eligible = Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::DELIVERED,
            'vehicle_plate' => 'ELG2B22',
            'value' => '250.00',
            'delivery_confirmed_at' => now(),
        ]);
        CteDocument::factory()->authorized()->create([
            'register_id' => $eligible->id,
            'cte_number' => '7002',
        ]);

        // Ineligible: no authorized CT-e
        Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::DELIVERED,
            'vehicle_plate' => 'NOC3C33',
        ]);

        // Ineligible: not delivered
        $notDelivered = Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::INVOICED,
            'vehicle_plate' => 'INV4D44',
        ]);
        CteDocument::factory()->authorized()->create([
            'register_id' => $notDelivered->id,
            'cte_number' => '7003',
        ]);

        $this->actingAs($user)
            ->getJson(route('app.financial.payment-batches.eligible-registers', [
                'paymentBatch' => $batch,
                'q' => 'ELG2B22',
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $eligible->id)
            ->assertJsonPath('items.0.cte_number', '7002');

        $this->actingAs($user)
            ->post(route('app.financial.payment-batches.add-items', $batch), [
                'register_ids' => [$eligible->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('350.00', $batch->refresh()->total_amount);
        $this->assertDatabaseHas('payment_batch_items', [
            'payment_batch_id' => $batch->id,
            'register_id' => $eligible->id,
            'vehicle_plate' => 'ELG2B22',
            'cte_number' => '7002',
        ]);
    }

    public function test_confirmed_payment_batch_returns_no_eligible_registers_and_rejects_adding_items(): void
    {
        $user = User::factory()->create();
        $batch = PaymentBatch::factory()->create([
            'status' => PaymentBatchStatusEnum::CONFIRMED,
        ]);
        $eligible = Register::factory()->create([
            'company' => 'copart',
            'status' => RegisterStatusEnum::DELIVERED,
            'vehicle_plate' => 'CNF5E55',
            'delivery_confirmed_at' => now(),
        ]);
        CteDocument::factory()->authorized()->create([
            'register_id' => $eligible->id,
            'cte_number' => '7004',
        ]);

        $this->actingAs($user)
            ->getJson(route('app.financial.payment-batches.eligible-registers', $batch))
            ->assertOk()
            ->assertJsonCount(0, 'items');

        $this->actingAs($user)
            ->post(route('app.financial.payment-batches.add-items', $batch), [
                'register_ids' => [$eligible->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('payment_batch_items', [
            'payment_batch_id' => $batch->id,
            'register_id' => $eligible->id,
        ]);
    }

    public function test_authenticated_user_can_view_integration_inbox_index_and_show(): void
    {
        $user = User::factory()->create();
        $item = IntegrationInboxItem::query()->create([
            'source' => 'microsoft_graph',
            'external_id' => 'msg-test-001',
            'message_type' => 'removal_request',
            'status' => 'pending',
            'sender' => 'copart@example.com',
            'subject' => 'Pedido de remoção AAA1B23',
            'extracted_vehicle_id' => '998877',
            'extracted_vehicle_plate' => 'AAA1B23',
            'received_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('app.financial.integration-inbox.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Financial/IntegrationInbox/Index')
                ->has('items.data', 1)
            );

        $this->actingAs($user)
            ->get(route('app.financial.integration-inbox.show', $item))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Financial/IntegrationInbox/Show')
                ->where('item.id', $item->id)
            );
    }

    public function test_pending_checklist_item_can_be_dismissed_without_deleting_external_id(): void
    {
        $user = User::factory()->create();

        $item = IntegrationInboxItem::factory()->create([
            'message_type' => 'checklist',
            'status' => 'pending',
            'failure_reason' => 'invalid_body',
            'subject' => 'Checklist digital - 1181339',
            'extracted_vehicle_id' => null,
            'extracted_vehicle_plate' => null,
        ]);

        $this->actingAs($user)
            ->post(route('app.financial.integration-inbox.dismiss-checklist', $item))
            ->assertRedirect();

        $item->refresh();
        $this->assertSame('processed', $item->status);
        $this->assertNotNull($item->acknowledged_at);
        $this->assertSame($user->id, $item->acknowledged_by);
    }
}
