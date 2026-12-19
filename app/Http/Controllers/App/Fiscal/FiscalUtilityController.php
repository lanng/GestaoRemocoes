<?php

namespace App\Http\Controllers\App\Fiscal;

use App\Enums\AnttCargoTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Fiscal\CalculateAnttFreightRequest;
use App\Models\CiotVehicle;
use App\Models\City;
use App\Models\Company;
use App\Services\Ciot\CalculateAnttMinimumFreight;
use App\Services\Ciot\CepLookup;
use App\Services\Ciot\CityDistanceCalculator;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FiscalUtilityController extends Controller
{
    public function calculateAnttFreight(
        CalculateAnttFreightRequest $request,
        CalculateAnttMinimumFreight $calculator,
    ): JsonResponse {
        try {
            $result = $calculator->calculate(
                distanceKm: (float) $request->validated('distance_km'),
                axles: (int) $request->validated('axles'),
                cargoType: AnttCargoTypeEnum::from((string) $request->validated('cargo_type')),
                composicao: (bool) $request->validated('composicao'),
                altoDesempenho: (bool) $request->validated('alto_desempenho'),
                retornoVazio: (bool) $request->validated('retorno_vazio'),
            );

            return response()->json($result);
        } catch (DomainException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function anttBootstrap(): JsonResponse
    {
        $vehicles = CiotVehicle::query()
            ->where('is_active', true)
            ->orderBy('plate')
            ->get(['id', 'plate', 'type', 'axles', 'line', 'tare_kg', 'uf'])
            ->map(static fn (CiotVehicle $vehicle): array => [
                'id' => $vehicle->id,
                'plate' => $vehicle->plate,
                'type' => $vehicle->type,
                'axles' => (int) $vehicle->axles,
                'line' => $vehicle->line,
                'tare_kg' => $vehicle->tare_kg !== null ? (int) $vehicle->tare_kg : null,
                'uf' => $vehicle->uf,
            ])
            ->values();

        return response()->json([
            'cargo_types' => AnttCargoTypeEnum::options(),
            'vehicles' => $vehicles,
        ]);
    }

    public function searchCities(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        $cities = City::query()
            ->when($query !== '', function ($builder) use ($query): void {
                $builder->where(function ($nested) use ($query): void {
                    $nested->whereLike('name', "%{$query}%", caseSensitive: false)
                        ->orWhereLike('ibge_code', "%{$query}%", caseSensitive: false);
                });
            })
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'ibge_code', 'name', 'state'])
            ->map(static fn (City $city): array => [
                'id' => $city->id,
                'ibge_code' => $city->ibge_code,
                'name' => $city->name,
                'uf' => $city->state,
            ]);

        return response()->json(['cities' => $cities]);
    }

    public function calculateDistance(Request $request, CityDistanceCalculator $calculator): JsonResponse
    {
        $validated = $request->validate([
            'origin_ibge' => ['required', 'string', 'size:7'],
            'destination_ibge' => ['required', 'string', 'size:7'],
        ]);

        $origin = City::query()->where('ibge_code', $validated['origin_ibge'])->first();
        $destination = City::query()->where('ibge_code', $validated['destination_ibge'])->first();

        if ($origin === null || $destination === null) {
            return response()->json([
                'message' => 'Município de origem ou destino não encontrado na base local.',
            ], 422);
        }

        $km = $calculator->calculate($origin, $destination);

        if ($km === null) {
            return response()->json([
                'message' => 'Não foi possível calcular a distância rodoviária automaticamente para este par de municípios.',
            ], 422);
        }

        return response()->json([
            'distance_km' => round((float) $km, 2),
        ]);
    }

    public function lookupCep(string $cep, CepLookup $lookup): JsonResponse
    {
        $result = $lookup->lookup($cep);

        if ($result === null) {
            return response()->json([
                'message' => 'CEP não encontrado.',
            ], 404);
        }

        return response()->json($result);
    }

    public function storeInlineCompany(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'cnpj' => ['required', 'string', 'max:18'],
            'ie' => ['nullable', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'size:2'],
            'ibge_code' => ['nullable', 'string', 'size:7'],
            'cep' => ['nullable', 'string', 'max:10'],
            'street' => ['nullable', 'string', 'max:120'],
            'number' => ['nullable', 'string', 'max:30'],
            'district' => ['nullable', 'string', 'max:120'],
        ]);

        $company = Company::query()->create([
            'name' => $validated['name'],
            'cnpj' => $validated['cnpj'],
            'ie' => $validated['ie'] ?? null,
            'city' => $validated['city'] ?? null,
            'state' => $validated['state'] ?? null,
            'ibge_code' => $validated['ibge_code'] ?? null,
            'zipcode' => $validated['cep'] ?? null,
            'street' => $validated['street'] ?? null,
            'number' => $validated['number'] ?? null,
            'district' => $validated['district'] ?? null,
            'is_active' => true,
        ]);

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'cnpj' => $company->cnpj,
                'ie' => $company->ie,
                'city' => $company->city,
                'state' => $company->state,
                'ibge_code' => $company->ibge_code,
                'cep' => $company->zipcode,
            ],
        ], 201);
    }
}
