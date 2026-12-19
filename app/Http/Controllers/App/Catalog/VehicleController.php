<?php

namespace App\Http\Controllers\App\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\Catalog\UpsertVehicleRequest;
use App\Models\CiotVehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VehicleController extends Controller
{
    public function index(Request $request): Response
    {
        $chip = (string) $request->query('chip', 'all');
        $search = trim((string) $request->query('search', ''));

        $query = CiotVehicle::query()->orderBy('plate');

        if ($chip === 'automotor') {
            $query->where('type', CiotVehicle::TYPE_AUTOMOTOR);
        } elseif ($chip === 'reboque') {
            $query->where('type', CiotVehicle::TYPE_TRAILER);
        } elseif ($chip === 'active') {
            $query->where('is_active', true);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->whereLike('plate', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('rntrc', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('renavam', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('description', "%{$search}%", caseSensitive: false);
            });
        }

        $vehicles = $query->paginate(15)->withQueryString()->through(
            fn (CiotVehicle $vehicle): array => [
                'id' => $vehicle->id,
                'plate' => $vehicle->plate,
                'type' => $vehicle->type,
                'type_label' => $vehicle->type === CiotVehicle::TYPE_AUTOMOTOR ? 'Automotor' : 'Reboque',
                'axles' => $vehicle->axles,
                'rntrc' => $vehicle->rntrc,
                'renavam' => $vehicle->renavam,
                'tare_kg' => $vehicle->tare_kg,
                'capacity_kg' => $vehicle->capacity_kg,
                'uf' => $vehicle->uf,
                'line' => $vehicle->line,
                'line_label' => match ($vehicle->line) {
                    'vehicle_removal' => 'Remoção',
                    'tank_alcohol' => 'Tanque',
                    default => 'Todas',
                },
                'description' => $vehicle->description,
                'is_active' => (bool) $vehicle->is_active,
            ],
        );

        return Inertia::render('Catalog/Vehicles/Index', [
            'vehicles' => $vehicles,
            'filters' => [
                'chip' => $chip,
                'search' => $search,
            ],
            'kpis' => [
                'total' => CiotVehicle::query()->count(),
                'automotor' => CiotVehicle::query()->where('type', CiotVehicle::TYPE_AUTOMOTOR)->count(),
                'reboque' => CiotVehicle::query()->where('type', CiotVehicle::TYPE_TRAILER)->count(),
                'active' => CiotVehicle::query()->where('is_active', true)->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Catalog/Vehicles/Form', [
            'vehicle' => null,
            'options' => $this->formOptions(),
        ]);
    }

    public function store(UpsertVehicleRequest $request): RedirectResponse
    {
        $vehicle = CiotVehicle::query()->create($request->validated());

        return redirect()
            ->route('app.catalog.vehicles.index')
            ->with('success', "Veículo {$vehicle->plate} cadastrado com sucesso.");
    }

    public function edit(CiotVehicle $ciotVehicle): Response
    {
        return Inertia::render('Catalog/Vehicles/Form', [
            'vehicle' => [
                'id' => $ciotVehicle->id,
                'plate' => $ciotVehicle->plate,
                'type' => $ciotVehicle->type,
                'axles' => $ciotVehicle->axles,
                'rntrc' => $ciotVehicle->rntrc ?? '',
                'renavam' => $ciotVehicle->renavam ?? '',
                'tare_kg' => $ciotVehicle->tare_kg ?? '',
                'capacity_kg' => $ciotVehicle->capacity_kg ?? '',
                'capacity_m3' => $ciotVehicle->capacity_m3 ?? '',
                'type_rod' => $ciotVehicle->type_rod ?? '',
                'body_type' => $ciotVehicle->body_type ?? '01',
                'uf' => $ciotVehicle->uf ?? '',
                'line' => $ciotVehicle->line ?? '',
                'description' => $ciotVehicle->description ?? '',
                'is_active' => (bool) $ciotVehicle->is_active,
            ],
            'options' => $this->formOptions(),
        ]);
    }

    public function update(UpsertVehicleRequest $request, CiotVehicle $ciotVehicle): RedirectResponse
    {
        $ciotVehicle->update($request->validated());

        return redirect()
            ->route('app.catalog.vehicles.index')
            ->with('success', "Veículo {$ciotVehicle->plate} atualizado com sucesso.");
    }

    /**
     * @return array<string, list<array{value: string, label: string}>>
     */
    private function formOptions(): array
    {
        return [
            'types' => [
                ['value' => CiotVehicle::TYPE_AUTOMOTOR, 'label' => 'Automotor'],
                ['value' => CiotVehicle::TYPE_TRAILER, 'label' => 'Reboque'],
            ],
            'type_rod' => [
                ['value' => '01', 'label' => '01 · Truck'],
                ['value' => '02', 'label' => '02 · Toco'],
                ['value' => '03', 'label' => '03 · Cavalo mecânico'],
                ['value' => '04', 'label' => '04 · Van'],
                ['value' => '05', 'label' => '05 · Utilitário'],
                ['value' => '06', 'label' => '06 · Outros'],
            ],
            'body_type' => [
                ['value' => '00', 'label' => '00 · Não aplicável'],
                ['value' => '01', 'label' => '01 · Aberta'],
                ['value' => '02', 'label' => '02 · Fechada / baú'],
                ['value' => '03', 'label' => '03 · Graneleira'],
                ['value' => '04', 'label' => '04 · Porta-container'],
                ['value' => '05', 'label' => '05 · Sider'],
            ],
            'lines' => [
                ['value' => '', 'label' => 'Todas as linhas'],
                ['value' => 'vehicle_removal', 'label' => 'Remoção de veículos'],
                ['value' => 'tank_alcohol', 'label' => 'Tanque de álcool'],
            ],
        ];
    }
}
