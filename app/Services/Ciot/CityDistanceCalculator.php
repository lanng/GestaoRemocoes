<?php

namespace App\Services\Ciot;

use App\Models\City;
use App\Models\CityDistance;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Distância rodoviária entre municípios, em km, com cache local
 * (`city_distances`) e roteamento pelo OpenRouteService.
 */
class CityDistanceCalculator
{
    public function calculate(City $origin, City $destination): ?int
    {
        if ($origin->ibge_code === $destination->ibge_code) {
            return 0;
        }

        $cached = CityDistance::query()
            ->where('origin_ibge', $origin->ibge_code)
            ->where('destination_ibge', $destination->ibge_code)
            ->first();

        if ($cached !== null) {
            return $cached->km;
        }

        $coordinates = [
            $this->resolveCoordinates($origin),
            $this->resolveCoordinates($destination),
        ];

        if (in_array(null, $coordinates, true)) {
            return null;
        }

        $km = $this->fromOpenRouteService($coordinates) ?? $this->fromOsrm($coordinates);

        if ($km === null) {
            return null;
        }

        CityDistance::query()->create([
            'origin_ibge' => $origin->ibge_code,
            'destination_ibge' => $destination->ibge_code,
            'km' => $km,
            'fetched_at' => now(),
        ]);

        return $km;
    }

    /**
     * @return array{float, float}|null
     */
    protected function resolveCoordinates(City $city): ?array
    {
        $existing = $city->coordinates();
        if ($existing !== null) {
            return $existing;
        }

        $coords = $this->geocodeWithOpenRouteService($city) ?? $this->geocodeWithNominatim($city);
        if ($coords === null) {
            return null;
        }

        [$lng, $lat] = $coords;
        $city->forceFill([
            'latitude' => $lat,
            'longitude' => $lng,
        ])->save();

        return [$lng, $lat];
    }

    /**
     * @return array{float, float}|null
     */
    protected function geocodeWithOpenRouteService(City $city): ?array
    {
        $apiKey = config('ciot.distance.api_key');
        if (blank($apiKey)) {
            return null;
        }

        try {
            $response = Http::timeout((int) config('ciot.distance.timeout', 10))
                ->get('https://api.openrouteservice.org/geocode/search', [
                    'api_key' => (string) $apiKey,
                    'text' => "{$city->name}, {$city->state}, Brasil",
                    'boundary.country' => 'BRA',
                    'size' => 1,
                ]);
        } catch (Throwable) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        $coords = $response->json('features.0.geometry.coordinates');
        if (! is_array($coords) || count($coords) < 2 || ! is_numeric($coords[0]) || ! is_numeric($coords[1])) {
            return null;
        }

        return [(float) $coords[0], (float) $coords[1]];
    }

    /**
     * @return array{float, float}|null
     */
    protected function geocodeWithNominatim(City $city): ?array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'CopartRemocoes/1.0 (fiscal-distance-cache)',
                'Accept' => 'application/json',
            ])
                ->timeout((int) config('ciot.distance.timeout', 10))
                ->get('https://nominatim.openstreetmap.org/search', [
                    'city' => $city->name,
                    'state' => $city->state,
                    'country' => 'Brazil',
                    'format' => 'json',
                    'limit' => 1,
                ]);
        } catch (Throwable $exception) {
            $this->log("Nominatim indisponível para {$city->name}/{$city->state}", $exception);

            return null;
        }

        if ($response->failed()) {
            return null;
        }

        $lat = $response->json('0.lat');
        $lon = $response->json('0.lon');
        if (! is_numeric($lat) || ! is_numeric($lon)) {
            return null;
        }

        return [(float) $lon, (float) $lat];
    }

    /**
     * @param  list<array{float, float}|null>  $coordinates
     */
    protected function fromOsrm(array $coordinates): ?int
    {
        if (count($coordinates) < 2 || $coordinates[0] === null || $coordinates[1] === null) {
            return null;
        }

        [$lng1, $lat1] = $coordinates[0];
        [$lng2, $lat2] = $coordinates[1];

        try {
            $response = Http::timeout((int) config('ciot.distance.timeout', 10))
                ->get("https://router.project-osrm.org/route/v1/driving/{$lng1},{$lat1};{$lng2},{$lat2}", [
                    'overview' => 'false',
                ]);
        } catch (Throwable $exception) {
            $this->log('OSRM indisponível', $exception);

            return null;
        }

        if ($response->failed()) {
            $this->log("OSRM respondeu HTTP {$response->status()}");

            return null;
        }

        $distance = $response->json('routes.0.distance');
        if (! is_numeric($distance)) {
            return null;
        }

        return (int) round(((float) $distance) / 1000);
    }

    /**
     * @param  list<array{float, float}|null>  $coordinates
     */
    protected function fromOpenRouteService(array $coordinates): ?float
    {
        $apiKey = config('ciot.distance.api_key');

        if (blank($apiKey)) {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => (string) $apiKey,
                'Accept' => 'application/json',
            ])
                ->timeout((int) config('ciot.distance.timeout'))
                ->post((string) config('ciot.distance.openrouteservice_url'), [
                    'coordinates' => $coordinates,
                ]);
        } catch (Throwable $exception) {
            $this->log('OpenRouteService indisponível', $exception);

            return null;
        }

        if ($response->failed()) {
            $this->log("OpenRouteService respondeu HTTP {$response->status()}");

            return null;
        }

        $distance = $response->json('routes.0.summary.distance');

        if (! is_numeric($distance)) {
            return null;
        }

        return (int) round(((float) $distance) / 1000);
    }

    protected function log(string $message, ?Throwable $exception = null): void
    {
        Log::channel((string) config('ciot.log_channel'))
            ->warning("[ciot] {$message}".($exception !== null ? ': '.$exception->getMessage() : ''));
    }
}
