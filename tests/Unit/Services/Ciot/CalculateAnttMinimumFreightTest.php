<?php

namespace Tests\Unit\Services\Ciot;

use App\Enums\AnttCargoTypeEnum;
use App\Models\AnttFreightCoefficient;
use App\Models\AnttFreightTable;
use App\Services\Ciot\CalculateAnttMinimumFreight;
use Database\Seeders\AnttFreightTableSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalculateAnttMinimumFreightTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AnttFreightTableSeeder::class);
    }

    public function test_calculates_local_fallback_across_all_four_tables_and_empty_return(): void
    {
        config()->set('ciot.antt_calculator.live_enabled', false);
        $service = app(CalculateAnttMinimumFreight::class);

        $tableA = $service->calculate(500.0, 6, AnttCargoTypeEnum::CargaGeral, true, false, false);
        $tableB = $service->calculate(500.0, 6, AnttCargoTypeEnum::CargaGeral, false, false, false);
        $tableC = $service->calculate(500.0, 6, AnttCargoTypeEnum::CargaGeral, true, true, true);
        $tableD = $service->calculate(500.0, 6, AnttCargoTypeEnum::CargaGeral, false, true, true);

        $this->assertSame('fallback', $tableA['source']);
        $this->assertSame('A', $tableA['table_code']);
        $this->assertSame(0.0, $tableA['empty_return_value']);
        $this->assertSame('B', $tableB['table_code']);
        $this->assertSame('C', $tableC['table_code']);
        $this->assertSame('D', $tableD['table_code']);

        $expectedOutbound = round((500.0 * $tableD['ccd']) + $tableD['cc'], 2);
        $expectedEmptyReturn = round(0.92 * 500.0 * $tableD['ccd'], 2);
        $this->assertSame($expectedOutbound, $tableD['outbound_value']);
        $this->assertSame($expectedEmptyReturn, $tableD['empty_return_value']);
        $this->assertSame(round($expectedOutbound + $expectedEmptyReturn, 2), $tableD['minimum_freight']);
        $this->assertSame((int) round($tableD['minimum_freight'] * 100), $tableD['minimum_freight_cents']);
    }

    public function test_uses_live_antt_response_and_updates_local_cache_silently(): void
    {
        config()->set('ciot.antt_calculator.live_enabled', true);

        Http::fake([
            'https://calculadorafrete.antt.gov.br/*' => Http::sequence()
                ->push('<form><input name="__RequestVerificationToken" value="tok123" /></form>', 200)
                ->push('<div id="resultado-calculadora">CCD: R$ 7,1234 · CC: R$ 599,90</div>', 200),
        ]);

        $service = app(CalculateAnttMinimumFreight::class);
        $result = $service->calculate(200.0, 6, AnttCargoTypeEnum::GranelLiquido, false, true, true);

        $this->assertSame('live', $result['source']);
        $this->assertTrue($result['updated_local_cache']);
        $this->assertSame(7.1234, $result['ccd']);
        $this->assertSame(599.90, $result['cc']);

        $table = AnttFreightTable::active();
        $coeff = AnttFreightCoefficient::query()
            ->where('antt_freight_table_id', $table->id)
            ->where('table_code', 'D')
            ->where('cargo_type', '02')
            ->where('axles', 6)
            ->first();

        $this->assertNotNull($coeff);
        $this->assertSame('7.1234', (string) $coeff->ccd);
        $this->assertSame('599.90', (string) $coeff->cc);
    }

    public function test_falls_back_to_local_table_when_live_antt_fails(): void
    {
        config()->set('ciot.antt_calculator.live_enabled', true);

        Http::fake([
            'https://calculadorafrete.antt.gov.br/*' => Http::response('Service Unavailable', 503),
        ]);

        $service = app(CalculateAnttMinimumFreight::class);
        $result = $service->calculate(300.0, 5, AnttCargoTypeEnum::CargaGeral, false, true, false);

        $this->assertSame('fallback', $result['source']);
        $this->assertGreaterThan(0, $result['minimum_freight']);
    }

    public function test_rejects_invalid_eight_axle_count(): void
    {
        $service = app(CalculateAnttMinimumFreight::class);

        $this->expectException(DomainException::class);
        $service->calculate(100.0, 8, AnttCargoTypeEnum::CargaGeral, false, true, false, false);
    }
}
