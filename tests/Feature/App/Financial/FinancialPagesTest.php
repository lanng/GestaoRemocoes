<?php

namespace Tests\Feature\App\Financial;

use App\Enums\PaymentBatchStatusEnum;
use App\Models\IntegrationInboxItem;
use App\Models\PaymentBatch;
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
            );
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
}
