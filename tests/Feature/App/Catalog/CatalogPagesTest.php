<?php

namespace Tests\Feature\App\Catalog;

use App\Enums\CiotLineEnum;
use App\Models\CiotVehicle;
use App\Models\Company;
use App\Models\MdfeDriver;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_list_create_and_update_companies(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('app.catalog.companies.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Catalog/Companies/Index')
                ->has('kpis')
            );

        $this->actingAs($user)
            ->get(route('app.catalog.companies.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Catalog/Companies/Form'));

        $this->actingAs($user)
            ->post(route('app.catalog.companies.store'), [
                'name' => 'Copart Pátio Caçapava',
                'cnpj' => '14.517.191/0009-25',
                'ie' => 'ISENTO',
                'is_copart_yard' => true,
                'zipcode' => '12280-000',
                'street' => 'Rodovia Presidente Dutra',
                'number' => '100',
                'district' => 'Centro',
                'city' => 'Caçapava',
                'state' => 'sp',
                'ibge_code' => '3508504',
                'is_active' => true,
            ])
            ->assertRedirect(route('app.catalog.companies.index'));

        $company = Company::query()->where('cnpj', '14517191000925')->firstOrFail();
        $this->assertTrue($company->is_copart_yard);
        $this->assertSame('SP', $company->state);

        $this->actingAs($user)
            ->get(route('app.catalog.companies.edit', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Catalog/Companies/Form')
                ->where('company.id', $company->id)
            );

        $this->actingAs($user)
            ->put(route('app.catalog.companies.update', $company), [
                'name' => 'Copart Pátio Caçapava Atualizado',
                'cnpj' => '14517191000925',
                'ie' => '',
                'is_copart_yard' => false,
                'city' => 'Caçapava',
                'state' => 'SP',
                'is_active' => true,
            ])
            ->assertRedirect(route('app.catalog.companies.index'));

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'Copart Pátio Caçapava Atualizado',
            'is_copart_yard' => false,
        ]);
    }

    public function test_authenticated_user_can_list_create_and_update_fleet_vehicles(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('app.catalog.vehicles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Catalog/Vehicles/Index'));

        $this->actingAs($user)
            ->post(route('app.catalog.vehicles.store'), [
                'plate' => 'abc-1d23',
                'type' => CiotVehicle::TYPE_AUTOMOTOR,
                'axles' => 3,
                'rntrc' => '123456789',
                'renavam' => '12345678901',
                'tare_kg' => 8500,
                'type_rod' => '03',
                'body_type' => '01',
                'uf' => 'sp',
                'line' => 'vehicle_removal',
                'description' => 'Cavalo mecânico principal',
                'is_active' => true,
            ])
            ->assertRedirect(route('app.catalog.vehicles.index'));

        $vehicle = CiotVehicle::query()->where('plate', 'ABC1D23')->firstOrFail();
        $this->assertSame('SP', $vehicle->uf);

        $this->actingAs($user)
            ->get(route('app.catalog.vehicles.edit', $vehicle))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Catalog/Vehicles/Form')
                ->where('vehicle.id', $vehicle->id)
            );

        $this->actingAs($user)
            ->put(route('app.catalog.vehicles.update', $vehicle), [
                'plate' => 'ABC1D23',
                'type' => CiotVehicle::TYPE_TRAILER,
                'axles' => 3,
                'tare_kg' => 7000,
                'capacity_kg' => 25000,
                'body_type' => '01',
                'uf' => 'SP',
                'is_active' => true,
            ])
            ->assertRedirect(route('app.catalog.vehicles.index'));

        $this->assertDatabaseHas('ciot_vehicles', [
            'id' => $vehicle->id,
            'type' => CiotVehicle::TYPE_TRAILER,
            'capacity_kg' => 25000,
        ]);
    }

    public function test_authenticated_user_can_list_create_update_and_delete_mdfe_drivers(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('app.catalog.drivers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Catalog/Drivers/Index'));

        $this->actingAs($user)
            ->post(route('app.catalog.drivers.store'), [
                'name' => 'Carlos Motorista',
                'cpf' => '123.456.789-01',
                'line' => CiotLineEnum::VehicleRemoval->value,
                'is_default' => true,
                'is_active' => true,
            ])
            ->assertRedirect(route('app.catalog.drivers.index'));

        $driver = MdfeDriver::query()->where('cpf', '12345678901')->firstOrFail();
        $this->assertTrue($driver->is_default);

        $this->actingAs($user)
            ->put(route('app.catalog.drivers.update', $driver), [
                'name' => 'Carlos Motorista Tanque',
                'cpf' => '12345678901',
                'line' => CiotLineEnum::TankAlcohol->value,
                'is_default' => true,
                'is_active' => true,
            ])
            ->assertRedirect(route('app.catalog.drivers.index'));

        $driver->refresh();
        $this->assertSame('Carlos Motorista Tanque', $driver->name);
        $this->assertFalse($driver->is_default);

        $this->actingAs($user)
            ->delete(route('app.catalog.drivers.destroy', $driver))
            ->assertRedirect(route('app.catalog.drivers.index'));

        $this->assertDatabaseMissing('mdfe_drivers', ['id' => $driver->id]);
    }
}
