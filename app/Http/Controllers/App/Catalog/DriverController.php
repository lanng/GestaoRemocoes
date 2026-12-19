<?php

namespace App\Http\Controllers\App\Catalog;

use App\Enums\CiotLineEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Catalog\UpsertDriverRequest;
use App\Models\MdfeDriver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DriverController extends Controller
{
    public function index(Request $request): Response
    {
        $chip = (string) $request->query('chip', 'all');
        $search = trim((string) $request->query('search', ''));

        $query = MdfeDriver::query()->orderByDesc('is_default')->orderBy('name');

        if ($chip === 'active') {
            $query->where('is_active', true);
        } elseif ($chip === 'vehicle_removal') {
            $query->where('line', CiotLineEnum::VehicleRemoval->value);
        } elseif ($chip === 'tank_alcohol') {
            $query->where('line', CiotLineEnum::TankAlcohol->value);
        } elseif ($chip === 'general_cargo') {
            $query->where('line', CiotLineEnum::GeneralCargo->value);
        }

        if ($search !== '') {
            $digits = preg_replace('/\D/', '', $search) ?? '';

            $query->where(function ($builder) use ($search, $digits): void {
                $builder->whereLike('name', "%{$search}%", caseSensitive: false);

                if ($digits !== '') {
                    $builder->orWhereLike('cpf', "%{$digits}%", caseSensitive: false);
                }
            });
        }

        $drivers = $query->paginate(15)->withQueryString()->through(
            fn (MdfeDriver $driver): array => [
                'id' => $driver->id,
                'name' => $driver->name,
                'cpf_masked' => strlen((string) $driver->cpf) === 11
                    ? '***.***.'.substr((string) $driver->cpf, 6, 3).'-'.substr((string) $driver->cpf, 9, 2)
                    : (string) $driver->cpf,
                'line' => $driver->line,
                'line_label' => CiotLineEnum::tryFrom((string) $driver->line)?->label() ?? (string) $driver->line,
                'is_default' => (bool) $driver->is_default,
                'is_active' => (bool) $driver->is_active,
            ],
        );

        return Inertia::render('Catalog/Drivers/Index', [
            'drivers' => $drivers,
            'filters' => [
                'chip' => $chip,
                'search' => $search,
            ],
            'kpis' => [
                'total' => MdfeDriver::query()->count(),
                'active' => MdfeDriver::query()->where('is_active', true)->count(),
                'vehicle_removal' => MdfeDriver::query()->where('line', CiotLineEnum::VehicleRemoval->value)->count(),
                'tank_alcohol' => MdfeDriver::query()->where('line', CiotLineEnum::TankAlcohol->value)->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Catalog/Drivers/Form', [
            'driver' => null,
            'line_options' => $this->lineOptions(),
        ]);
    }

    public function store(UpsertDriverRequest $request): RedirectResponse
    {
        $driver = MdfeDriver::query()->create($request->validated());

        return redirect()
            ->route('app.catalog.drivers.index')
            ->with('success', "Motorista \"{$driver->name}\" cadastrado com sucesso.");
    }

    public function edit(MdfeDriver $mdfeDriver): Response
    {
        return Inertia::render('Catalog/Drivers/Form', [
            'driver' => [
                'id' => $mdfeDriver->id,
                'name' => $mdfeDriver->name,
                'cpf' => $mdfeDriver->cpf,
                'line' => $mdfeDriver->line,
                'is_default' => (bool) $mdfeDriver->is_default,
                'is_active' => (bool) $mdfeDriver->is_active,
            ],
            'line_options' => $this->lineOptions(),
        ]);
    }

    public function update(UpsertDriverRequest $request, MdfeDriver $mdfeDriver): RedirectResponse
    {
        $mdfeDriver->update($request->validated());

        return redirect()
            ->route('app.catalog.drivers.index')
            ->with('success', "Motorista \"{$mdfeDriver->name}\" atualizado com sucesso.");
    }

    public function destroy(MdfeDriver $mdfeDriver): RedirectResponse
    {
        $name = $mdfeDriver->name;
        $mdfeDriver->delete();

        return redirect()
            ->route('app.catalog.drivers.index')
            ->with('success', "Motorista \"{$name}\" removido com sucesso.");
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function lineOptions(): array
    {
        return array_map(
            static fn (CiotLineEnum $line): array => ['value' => $line->value, 'label' => $line->label()],
            CiotLineEnum::cases(),
        );
    }
}
