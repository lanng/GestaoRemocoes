<?php

namespace Tests\Feature\App\Fiscal;

use App\Enums\CteDocumentStatusEnum;
use App\Enums\CteEmissionBatchStatusEnum;
use App\Models\CteDocument;
use App\Models\CteEmissionBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CtePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_view_cte_pages(): void
    {
        $user = User::factory()->create();
        $document = CteDocument::factory()->create([
            'status' => CteDocumentStatusEnum::DRAFT,
            'emitter' => 'direct',
        ]);

        $this->actingAs($user)
            ->get(route('app.fiscal.cte.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Cte/Index')
                ->has('documents.data', 1)
            );

        $this->actingAs($user)
            ->get(route('app.fiscal.cte.create-avulso'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Fiscal/Cte/CreateAvulso'));

        $this->actingAs($user)
            ->get(route('app.fiscal.cte.create-alcohol'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Fiscal/Cte/CreateAlcohol'));

        $this->actingAs($user)
            ->get(route('app.fiscal.cte.show', $document))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Cte/Show')
                ->where('document.id', $document->id)
            );
    }

    public function test_authenticated_user_can_view_cte_batches_pages(): void
    {
        $user = User::factory()->create();
        $batch = CteEmissionBatch::factory()->create([
            'status' => CteEmissionBatchStatusEnum::DRAFT,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('app.fiscal.batches.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/CteBatches/Index')
                ->has('batches.data', 1)
            );

        $this->actingAs($user)
            ->get(route('app.fiscal.batches.show', $batch))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/CteBatches/Show')
                ->where('batch.id', $batch->id)
            );
    }
}
