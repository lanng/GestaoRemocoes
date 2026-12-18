<?php

namespace Tests\Feature\App\Fiscal;

use App\Models\User;
use Database\Seeders\AnttFreightTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnttFreightCalculatorEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AnttFreightTableSeeder::class);
        config()->set('ciot.antt_calculator.live_enabled', false);
    }

    public function test_authenticated_user_can_calculate_antt_freight_floor(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('app.api.antt.calculate'), [
            'distance_km' => 450.5,
            'axles' => 6,
            'cargo_type' => '02',
            'composicao' => false,
            'alto_desempenho' => true,
            'retorno_vazio' => true,
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'source',
                'table_code',
                'table_label',
                'portaria_name',
                'ccd',
                'cc',
                'outbound_value',
                'empty_return_value',
                'minimum_freight',
                'minimum_freight_cents',
            ])
            ->assertJsonPath('table_code', 'D')
            ->assertJsonPath('source', 'fallback');
    }

    public function test_validates_invalid_axles_and_distance(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('app.api.antt.calculate'), [
            'distance_km' => 0,
            'axles' => 8,
            'cargo_type' => '05',
            'composicao' => false,
            'alto_desempenho' => true,
            'retorno_vazio' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['distance_km', 'axles']);
    }

    public function test_guest_cannot_access_antt_calculator_endpoint(): void
    {
        $this->postJson(route('app.api.antt.calculate'), [])->assertUnauthorized();
    }

    public function test_auto_seeds_active_antt_table_when_database_is_empty(): void
    {
        \App\Models\AnttFreightTable::query()->delete();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('app.api.antt.calculate'), [
            'distance_km' => 326,
            'axles' => 4,
            'cargo_type' => '08',
            'composicao' => false,
            'alto_desempenho' => true,
            'retorno_vazio' => true,
        ])->assertOk()
            ->assertJsonPath('table_code', 'D');

        $this->assertDatabaseHas('antt_freight_tables', ['is_active' => true]);
    }
}
