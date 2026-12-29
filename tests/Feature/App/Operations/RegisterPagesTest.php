<?php

namespace Tests\Feature\App\Operations;

use App\Enums\RegisterStatusEnum;
use App\Models\Register;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegisterPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_list_and_filter_registers_including_multi_plate_search(): void
    {
        $user = User::factory()->create();

        Register::factory()->create([
            'vehicle_plate' => 'AAA1B23',
            'status' => RegisterStatusEnum::PENDING,
        ]);
        Register::factory()->create([
            'vehicle_plate' => 'BBB2C34',
            'status' => RegisterStatusEnum::AVAILABLE,
        ]);
        Register::factory()->create([
            'vehicle_plate' => 'CCC3D45',
            'status' => RegisterStatusEnum::COLLECTED,
        ]);

        $this->actingAs($user)
            ->get(route('app.operations.registers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Operations/Registers/Index')
                ->has('registers.data', 3)
            );

        $this->actingAs($user)
            ->get(route('app.operations.registers.index', ['search' => 'AAA1B23, BBB2C34']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Operations/Registers/Index')
                ->has('registers.data', 2)
            );
    }

    public function test_authenticated_user_can_create_view_edit_and_delete_register(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('app.operations.registers.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Operations/Registers/Form'));

        $this->actingAs($user)
            ->post(route('app.operations.registers.store'), [
                'company' => 'millan',
                'vehicle_model' => 'ONIX 1.0',
                'vehicle_plate' => 'xyz-9a88',
                'origin_city' => 'Presidente Prudente',
                'destination_city' => 'Caçapava',
                'vehicle_id' => 123456,
                'deadline_withdraw' => '2026-12-20',
                'deadline_delivery' => '2026-12-22',
                'status' => RegisterStatusEnum::PENDING->value,
                'value' => '1.250,50',
                'fipe_value' => '52.000,00',
                'insurance' => 'TOKIO MARINE',
            ])
            ->assertRedirect();

        $register = Register::query()->where('vehicle_plate', 'XYZ9A88')->firstOrFail();
        $this->assertSame('1250.50', (string) $register->value);

        $this->actingAs($user)
            ->get(route('app.operations.registers.show', $register))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Operations/Registers/Show')
                ->where('register.id', $register->id)
            );

        $this->actingAs($user)
            ->put(route('app.operations.registers.update', $register), [
                'company' => 'millan',
                'vehicle_model' => 'ONIX PLUS',
                'vehicle_plate' => 'XYZ9A88',
                'origin_city' => 'Presidente Prudente',
                'destination_city' => 'Itaquaquecetuba',
                'vehicle_id' => 123456,
                'deadline_withdraw' => '2026-12-20',
                'deadline_delivery' => '2026-12-23',
                'status' => RegisterStatusEnum::AVAILABLE->value,
                'value' => '1.500,00',
            ])
            ->assertRedirect(route('app.operations.registers.show', $register));

        $this->assertDatabaseHas('registers', [
            'id' => $register->id,
            'vehicle_model' => 'ONIX PLUS',
            'status' => RegisterStatusEnum::AVAILABLE->value,
        ]);

        $this->actingAs($user)
            ->delete(route('app.operations.registers.destroy', $register))
            ->assertRedirect(route('app.operations.registers.index'));

        $this->assertDatabaseMissing('registers', ['id' => $register->id]);
    }

    public function test_authenticated_user_can_update_condition_cell_color_and_status_quickly(): void
    {
        $user = User::factory()->create();
        $register = Register::factory()->create([
            'status' => RegisterStatusEnum::PENDING,
        ]);

        $this->actingAs($user)
            ->patch(route('app.operations.registers.condition', $register), [
                'condition' => 'ANDA',
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->patch(route('app.operations.registers.color', $register), [
                'attribute' => 'destination_city_color',
                'color' => 'green',
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('app.operations.registers.status', $register), [
                'status' => RegisterStatusEnum::COLLECTED->value,
                'collected_date' => '2026-12-18',
                'driver' => 'João',
                'driver_plate' => 'abc1d23',
            ])
            ->assertRedirect();

        $register->refresh();
        $this->assertSame('ANDA', $register->condition);
        $this->assertSame('green', $register->destination_city_color);
        $this->assertSame(RegisterStatusEnum::COLLECTED, $register->status);
        $this->assertSame('ABC1D23', $register->driver_plate);
    }

    public function test_column_filters_filter_by_color_cities_and_deadline_dates(): void
    {
        $user = User::factory()->create();

        Register::factory()->create([
            'vehicle_plate' => 'RED1A11',
            'origin_city' => 'Presidente Prudente',
            'destination_city' => 'Caçapava',
            'destination_city_color' => 'green',
            'deadline_withdraw' => '2026-12-20',
            'status' => RegisterStatusEnum::AVAILABLE,
        ]);

        Register::factory()->create([
            'vehicle_plate' => 'BLU2B22',
            'origin_city' => 'São Carlos',
            'destination_city' => 'Itaquaquecetuba',
            'destination_city_color' => 'yellow',
            'deadline_withdraw' => '2026-12-25',
            'status' => RegisterStatusEnum::PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('app.operations.registers.index', [
                'destination_city_color' => 'green',
                'origin_cities' => ['Presidente Prudente'],
                'deadline_withdraw_from' => '2026-12-19',
                'deadline_withdraw_until' => '2026-12-21',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Operations/Registers/Index')
                ->has('registers.data', 1)
                ->where('registers.data.0.vehicle_plate', 'RED1A11')
            );
    }

    public function test_city_filter_options_only_include_operational_statuses_by_default(): void
    {
        $user = User::factory()->create();

        Register::factory()->create([
            'origin_city' => 'ADAMANTINA',
            'destination_city' => 'ITAQUAQUECETUBA',
            'status' => RegisterStatusEnum::PENDING,
        ]);
        Register::factory()->create([
            'origin_city' => 'BAURU',
            'destination_city' => 'OSASCO',
            'status' => RegisterStatusEnum::COLLECTED,
        ]);
        Register::factory()->create([
            'origin_city' => 'ASSIS',
            'destination_city' => 'CACAPAVA',
            'status' => RegisterStatusEnum::AVAILABLE,
        ]);
        Register::factory()->create([
            'origin_city' => 'MARILIA',
            'destination_city' => 'GUARULHOS',
            'status' => RegisterStatusEnum::PENDING_DAILY_RATES,
        ]);
        Register::factory()->create([
            'origin_city' => 'CIDADE ENTREGUE',
            'destination_city' => 'DESTINO ENTREGUE',
            'status' => RegisterStatusEnum::DELIVERED,
        ]);
        Register::factory()->create([
            'origin_city' => 'CIDADE PAGA',
            'destination_city' => 'DESTINO PAGO',
            'status' => RegisterStatusEnum::PAID,
        ]);

        $this->actingAs($user)
            ->get(route('app.operations.registers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Operations/Registers/Index')
                ->where('origin_cities', ['ADAMANTINA', 'ASSIS', 'BAURU', 'MARILIA'])
                ->where('destination_cities', ['CACAPAVA', 'GUARULHOS', 'ITAQUAQUECETUBA', 'OSASCO'])
            );

        $this->actingAs($user)
            ->get(route('app.operations.registers.index', ['status' => RegisterStatusEnum::DELIVERED->value]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Operations/Registers/Index')
                ->where('origin_cities', ['CIDADE ENTREGUE'])
                ->where('destination_cities', ['DESTINO ENTREGUE'])
            );
    }
}
