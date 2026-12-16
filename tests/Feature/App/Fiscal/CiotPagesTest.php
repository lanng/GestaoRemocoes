<?php

namespace Tests\Feature\App\Fiscal;

use App\Enums\CiotStatusEnum;
use App\Models\Ciot;
use App\Models\CiotVehicle;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CiotPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_view_ciot_index_create_and_show(): void
    {
        $user = User::factory()->create();
        $ciot = Ciot::factory()->create([
            'status' => CiotStatusEnum::DRAFT,
        ]);

        $this->actingAs($user)
            ->get(route('app.fiscal.ciot.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Ciot/Index')
                ->has('ciots.data', 1)
                ->has('kpis.certificate')
            );

        $this->actingAs($user)
            ->get(route('app.fiscal.ciot.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Ciot/Form')
                ->where('ciot', null)
            );

        $this->actingAs($user)
            ->get(route('app.fiscal.ciot.show', $ciot))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Ciot/Show')
                ->where('ciot.id', $ciot->id)
                ->where('ciot.can.edit', true)
            );
    }

    public function test_can_create_draft_ciot_and_delete_it(): void
    {
        $user = User::factory()->create();
        $payer = Company::factory()->create(['is_active' => true, 'cnpj' => '12345678000190']);
        $delivery = Company::factory()->create(['is_active' => true, 'cnpj' => '23456789000111']);
        $vehicle = CiotVehicle::factory()->create(['is_active' => true, 'type' => 'automotor']);

        $response = $this->actingAs($user)->post(route('app.fiscal.ciot.store'), [
            'line' => 'vehicle_removal',
            'operation_type' => 'lotation',
            'payer_id' => $payer->id,
            'delivery_payer_id' => $delivery->id,
            'additional_payers' => [],
            'origin' => ['cep' => '01310-100', 'cidade' => 'São Paulo', 'uf' => 'SP', 'ibge' => '3550308'],
            'destination' => ['cep' => '32604-000', 'cidade' => 'Betim', 'uf' => 'MG', 'ibge' => '3106705'],
            'distance_km' => '574,20',
            'freight_value' => '4.310,00',
            'cargo_weight_kg' => '4.000,00',
            'vehicle_ids' => [$vehicle->id],
            'travel_start_at' => today()->format('Y-m-d'),
            'travel_end_at' => today()->addDay()->format('Y-m-d'),
            'indicators' => [
                'ind_alto_desempenho' => true,
                'ind_retorno_vazio' => true,
                'composicao_veicular' => false,
            ],
            'emit_now' => false,
        ]);

        $ciot = Ciot::query()->latest('id')->firstOrFail();
        $response->assertRedirect(route('app.fiscal.ciot.show', $ciot));
        $this->assertSame(431000, $ciot->freight_value_cents);
        $this->assertSame(CiotStatusEnum::DRAFT, $ciot->status);

        $this->actingAs($user)
            ->delete(route('app.fiscal.ciot.destroy', $ciot))
            ->assertRedirect(route('app.fiscal.ciot.index'));

        $this->assertDatabaseMissing('ciots', ['id' => $ciot->id]);
    }
}
