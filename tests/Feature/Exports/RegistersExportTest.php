<?php

namespace Tests\Feature\Exports;

use App\Exports\RegistersExport;
use App\Models\Register;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class RegistersExportTest extends TestCase
{
    public function test_registers_can_be_exported_as_a_readable_xlsx_with_localized_values(): void
    {
        Storage::fake('local');
        app()->setLocale('pt_BR');
        $register = Register::factory()->make([
            'vehicle_model' => 'CITROËN C3',
            'vehicle_plate' => 'ABC1D23',
            'origin_city' => 'São Paulo',
            'destination_city' => 'Pirapora',
            'deadline_delivery' => '2026-11-30',
            'status' => 'analysis',
            'tow_yard' => 'Pátio Central',
        ]);
        $registerWithoutDeadline = Register::factory()->make([
            'deadline_delivery' => null,
            'status' => 'pending',
        ]);

        $this->assertTrue(Excel::store(
            new RegistersExport(collect([$register, $registerWithoutDeadline])),
            'registers.xlsx',
            'local',
            ExcelFormat::XLSX,
        ));

        $spreadsheet = IOFactory::load(Storage::disk('local')->path('registers.xlsx'));

        try {
            $rows = $spreadsheet->getActiveSheet()->toArray();

            $this->assertSame([
                'Veículo', 'Placa', 'Cidade Origem', 'Cidade Destino',
                'Data Limite Entrega', 'Situação', 'Pátio',
            ], $rows[0]);
            $this->assertSame([
                'CITROËN C3', 'ABC1D23', 'São Paulo', 'Pirapora',
                '30/11/2026', 'Análise', 'Pátio Central',
            ], $rows[1]);
            $this->assertEmpty($rows[2][4]);
            $this->assertSame('Pendente', $rows[2][5]);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    public function test_exporting_an_empty_collection_still_produces_xlsx_headings(): void
    {
        Storage::fake('local');

        $this->assertTrue(Excel::store(
            new RegistersExport(collect()),
            'empty-registers.xlsx',
            'local',
            ExcelFormat::XLSX,
        ));

        $spreadsheet = IOFactory::load(Storage::disk('local')->path('empty-registers.xlsx'));

        try {
            $this->assertSame(
                [(new RegistersExport(collect()))->headings()],
                $spreadsheet->getActiveSheet()->toArray(),
            );
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }
}
