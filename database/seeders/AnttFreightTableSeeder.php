<?php

namespace Database\Seeders;

use App\Enums\AnttCargoTypeEnum;
use App\Enums\AnttFreightTableCodeEnum;
use App\Models\AnttFreightCoefficient;
use App\Models\AnttFreightTable;
use Illuminate\Database\Seeder;

class AnttFreightTableSeeder extends Seeder
{
    /** @var list<int> */
    public const VALID_AXLES = [2, 3, 4, 5, 6, 7, 9];

    public function run(): void
    {
        $table = AnttFreightTable::query()->firstOrCreate(
            ['name' => 'Portaria SUROC nº 22/2026'],
            [
                'effective_from' => '2026-09-30',
                'diesel_reference_price' => 7.33,
                'is_active' => true,
                'notes' => 'Tabela base de referência local; coeficientes sincronizados automaticamente via consulta ao vivo ANTT.',
            ],
        );

        $baseCcd = [
            2 => 3.1245,
            3 => 4.0182,
            4 => 4.7820,
            5 => 5.5140,
            6 => 6.2890,
            7 => 6.9415,
            9 => 7.8920,
        ];

        $baseCc = [
            2 => 284.50,
            3 => 342.10,
            4 => 398.40,
            5 => 446.80,
            6 => 512.30,
            7 => 564.00,
            9 => 638.90,
        ];

        $tableMultipliers = [
            'A' => 1.00,
            'B' => 0.91,
            'C' => 1.06,
            'D' => 0.96,
        ];

        $rows = [];
        $now = now();

        foreach (AnttFreightTableCodeEnum::cases() as $tableCode) {
            $tMult = $tableMultipliers[$tableCode->value];

            foreach (AnttCargoTypeEnum::cases() as $cargoType) {
                $cMult = match ($cargoType) {
                    AnttCargoTypeEnum::PerigosaGranelSolido,
                    AnttCargoTypeEnum::PerigosaGranelLiquido,
                    AnttCargoTypeEnum::PerigosaFrigorificada,
                    AnttCargoTypeEnum::PerigosaConteinerizada,
                    AnttCargoTypeEnum::PerigosaCargaGeral,
                    AnttCargoTypeEnum::GranelPressurizada => 1.14,
                    AnttCargoTypeEnum::Frigorificada => 1.08,
                    AnttCargoTypeEnum::GranelLiquido => 1.05,
                    default => 1.00,
                };

                foreach (self::VALID_AXLES as $axles) {
                    $rows[] = [
                        'antt_freight_table_id' => $table->id,
                        'table_code' => $tableCode->value,
                        'cargo_type' => $cargoType->value,
                        'axles' => $axles,
                        'ccd' => round($baseCcd[$axles] * $tMult * $cMult, 4),
                        'cc' => round($baseCc[$axles] * $tMult * $cMult, 2),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        AnttFreightCoefficient::query()->upsert(
            $rows,
            ['antt_freight_table_id', 'table_code', 'cargo_type', 'axles'],
            ['ccd', 'cc', 'updated_at'],
        );
    }
}
