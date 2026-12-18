<?php

namespace App\Services\Ciot;

use App\Enums\AnttCargoTypeEnum;
use App\Enums\AnttFreightTableCodeEnum;
use App\Models\AnttFreightCoefficient;
use App\Models\AnttFreightTable;
use Database\Seeders\AnttFreightTableSeeder;
use DomainException;
use Illuminate\Support\Facades\Http;
use Throwable;

class CalculateAnttMinimumFreight
{
    /** @var list<int> */
    public const VALID_AXLES = [2, 3, 4, 5, 6, 7, 9];

    private const LIVE_URL = 'https://calculadorafrete.antt.gov.br/';

    /**
     * @return array{
     *     source: 'live'|'fallback',
     *     table_code: string,
     *     table_label: string,
     *     portaria_name: string,
     *     effective_from: ?string,
     *     distance_km: float,
     *     axles: int,
     *     cargo_type: string,
     *     cargo_type_label: string,
     *     composicao: bool,
     *     alto_desempenho: bool,
     *     retorno_vazio: bool,
     *     ccd: float,
     *     cc: float,
     *     outbound_value: float,
     *     empty_return_value: float,
     *     minimum_freight: float,
     *     minimum_freight_cents: int,
     *     updated_local_cache: bool
     * }
     */
    public function calculate(
        float $distanceKm,
        int $axles,
        AnttCargoTypeEnum $cargoType,
        bool $composicao,
        bool $altoDesempenho,
        bool $retornoVazio,
        bool $allowLiveLookup = true,
    ): array {
        if ($distanceKm <= 0) {
            throw new DomainException('A distância em quilômetros deve ser maior que zero.');
        }

        if (! in_array($axles, self::VALID_AXLES, true)) {
            throw new DomainException('Quantidade de eixos inválida para a tabela ANTT (permitidos: 2, 3, 4, 5, 6, 7 ou 9).');
        }

        $tableCode = AnttFreightTableCodeEnum::resolve($composicao, $altoDesempenho);
        $activeTable = AnttFreightTable::active();

        if ($activeTable === null) {
            app(AnttFreightTableSeeder::class)->run();
            $activeTable = AnttFreightTable::active();
        }

        if ($allowLiveLookup && (bool) config('ciot.antt_calculator.live_enabled', true)) {
            $live = $this->tryLiveLookup($distanceKm, $axles, $cargoType, $composicao, $altoDesempenho, $retornoVazio);

            if ($live !== null) {
                $updatedCache = $this->syncLocalCoefficient(
                    $activeTable,
                    $tableCode,
                    $cargoType,
                    $axles,
                    $live['ccd'],
                    $live['cc'],
                );

                return $this->buildResult(
                    source: 'live',
                    tableCode: $tableCode,
                    activeTable: $activeTable,
                    distanceKm: $distanceKm,
                    axles: $axles,
                    cargoType: $cargoType,
                    composicao: $composicao,
                    altoDesempenho: $altoDesempenho,
                    retornoVazio: $retornoVazio,
                    ccd: $live['ccd'],
                    cc: $live['cc'],
                    updatedLocalCache: $updatedCache,
                );
            }
        }

        if ($activeTable === null) {
            throw new DomainException('Nenhuma tabela de piso mínimo ANTT ativa encontrada no banco de dados.');
        }

        $coefficient = AnttFreightCoefficient::query()
            ->where('antt_freight_table_id', $activeTable->id)
            ->where('table_code', $tableCode->value)
            ->where('cargo_type', $cargoType->value)
            ->where('axles', $axles)
            ->first();

        if ($coefficient === null) {
            throw new DomainException("Coeficiente ANTT não encontrado para Tabela {$tableCode->value}, carga {$cargoType->value} e {$axles} eixos.");
        }

        return $this->buildResult(
            source: 'fallback',
            tableCode: $tableCode,
            activeTable: $activeTable,
            distanceKm: $distanceKm,
            axles: $axles,
            cargoType: $cargoType,
            composicao: $composicao,
            altoDesempenho: $altoDesempenho,
            retornoVazio: $retornoVazio,
            ccd: (float) $coefficient->ccd,
            cc: (float) $coefficient->cc,
            updatedLocalCache: false,
        );
    }

    /**
     * @return array{ccd: float, cc: float}|null
     */
    private function tryLiveLookup(
        float $distanceKm,
        int $axles,
        AnttCargoTypeEnum $cargoType,
        bool $composicao,
        bool $altoDesempenho,
        bool $retornoVazio,
    ): ?array {
        try {
            $timeout = (int) config('ciot.antt_calculator.timeout_seconds', 5);
            $get = Http::timeout($timeout)->retry(1, 200)->get(self::LIVE_URL);

            if (! $get->successful()) {
                return null;
            }

            $body = $get->body();
            if (! preg_match('/name="__RequestVerificationToken"[^>]*value="([^"]+)"/i', $body, $tokenMatch)) {
                return null;
            }

            $cookies = collect($get->cookies()->toArray())
                ->mapWithKeys(static fn (array $cookie): array => [$cookie['Name'] => $cookie['Value']])
                ->all();

            $post = Http::timeout($timeout)
                ->withCookies($cookies, 'calculadorafrete.antt.gov.br')
                ->withHeaders([
                    'X-Requested-With' => 'XMLHttpRequest',
                ])
                ->asForm()
                ->post(self::LIVE_URL, [
                    '__RequestVerificationToken' => $tokenMatch[1],
                    'Filtro.IdTipoCarga' => ltrim($cargoType->value, '0'),
                    'Filtro.NumeroEixos' => (string) $axles,
                    'Filtro.Distancia' => (string) max(1, (int) round($distanceKm)),
                    'Filtro.CargaLotacao' => $composicao ? 'true' : 'false',
                    'Filtro.AltoDesempenho' => $altoDesempenho ? 'true' : 'false',
                    'Filtro.RetornoVazio' => $retornoVazio ? 'true' : 'false',
                ]);

            if (! $post->successful()) {
                return null;
            }

            return $this->parseLiveCoefficients($post->body());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{ccd: float, cc: float}|null
     */
    private function parseLiveCoefficients(string $html): ?array
    {
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $ccdMatched = preg_match('/\(CCD\)\s*:\s*([0-9]+(?:\.[0-9]{3})*,[0-9]{2,4})/i', $plain, $ccdMatch)
            || preg_match('/\bCCD\b[^0-9]*([0-9]+(?:\.[0-9]{3})*,[0-9]{2,4})/i', $plain, $ccdMatch);

        $ccMatched = preg_match('/\(CC\)\s*:\s*([0-9]+(?:\.[0-9]{3})*,[0-9]{2})/i', $plain, $ccMatch)
            || preg_match('/\bCC\b[^0-9]*([0-9]+(?:\.[0-9]{3})*,[0-9]{2})/i', $plain, $ccMatch);

        if (! $ccdMatched || ! $ccMatched) {
            return null;
        }

        $ccd = $this->parsePtbrFloat($ccdMatch[1]);
        $cc = $this->parsePtbrFloat($ccMatch[1]);

        if ($ccd <= 0 || $cc < 0) {
            return null;
        }

        return [
            'ccd' => round($ccd, 4),
            'cc' => round($cc, 2),
        ];
    }

    private function parsePtbrFloat(string $value): float
    {
        return (float) str_replace(['.', ','], ['', '.'], trim($value));
    }

    private function syncLocalCoefficient(
        ?AnttFreightTable $activeTable,
        AnttFreightTableCodeEnum $tableCode,
        AnttCargoTypeEnum $cargoType,
        int $axles,
        float $ccd,
        float $cc,
    ): bool {
        if ($activeTable === null) {
            return false;
        }

        $existing = AnttFreightCoefficient::query()
            ->where('antt_freight_table_id', $activeTable->id)
            ->where('table_code', $tableCode->value)
            ->where('cargo_type', $cargoType->value)
            ->where('axles', $axles)
            ->first();

        if ($existing !== null && abs((float) $existing->ccd - $ccd) < 0.0001 && abs((float) $existing->cc - $cc) < 0.01) {
            return false;
        }

        AnttFreightCoefficient::query()->updateOrCreate(
            [
                'antt_freight_table_id' => $activeTable->id,
                'table_code' => $tableCode->value,
                'cargo_type' => $cargoType->value,
                'axles' => $axles,
            ],
            [
                'ccd' => $ccd,
                'cc' => $cc,
            ],
        );

        return true;
    }

    /**
     * @param  'live'|'fallback'  $source
     * @return array{
     *     source: 'live'|'fallback',
     *     table_code: string,
     *     table_label: string,
     *     portaria_name: string,
     *     effective_from: ?string,
     *     distance_km: float,
     *     axles: int,
     *     cargo_type: string,
     *     cargo_type_label: string,
     *     composicao: bool,
     *     alto_desempenho: bool,
     *     retorno_vazio: bool,
     *     ccd: float,
     *     cc: float,
     *     outbound_value: float,
     *     empty_return_value: float,
     *     minimum_freight: float,
     *     minimum_freight_cents: int,
     *     updated_local_cache: bool
     * }
     */
    private function buildResult(
        string $source,
        AnttFreightTableCodeEnum $tableCode,
        ?AnttFreightTable $activeTable,
        float $distanceKm,
        int $axles,
        AnttCargoTypeEnum $cargoType,
        bool $composicao,
        bool $altoDesempenho,
        bool $retornoVazio,
        float $ccd,
        float $cc,
        bool $updatedLocalCache,
    ): array {
        $outbound = round(($distanceKm * $ccd) + $cc, 2);
        $emptyReturn = $retornoVazio ? round(0.92 * $distanceKm * $ccd, 2) : 0.0;
        $minimumFreight = round($outbound + $emptyReturn, 2);

        return [
            'source' => $source,
            'table_code' => $tableCode->value,
            'table_label' => $tableCode->label(),
            'portaria_name' => $activeTable?->name ?? 'Tabela Oficial ANTT',
            'effective_from' => $activeTable?->effective_from?->format('d/m/Y'),
            'distance_km' => round($distanceKm, 2),
            'axles' => $axles,
            'cargo_type' => $cargoType->value,
            'cargo_type_label' => $cargoType->label(),
            'composicao' => $composicao,
            'alto_desempenho' => $altoDesempenho,
            'retorno_vazio' => $retornoVazio,
            'ccd' => round($ccd, 4),
            'cc' => round($cc, 2),
            'outbound_value' => $outbound,
            'empty_return_value' => $emptyReturn,
            'minimum_freight' => $minimumFreight,
            'minimum_freight_cents' => (int) round($minimumFreight * 100),
            'updated_local_cache' => $updatedLocalCache,
        ];
    }
}
