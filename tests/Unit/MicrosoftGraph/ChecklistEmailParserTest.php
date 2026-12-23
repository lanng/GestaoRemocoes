<?php

namespace Tests\Unit\MicrosoftGraph;

use App\Services\MicrosoftGraph\ChecklistEmailParser;
use PHPUnit\Framework\TestCase;

class ChecklistEmailParserTest extends TestCase
{
    public function test_it_extracts_the_vehicle_id_and_plate_from_a_valid_checklist_email(): void
    {
        $result = (new ChecklistEmailParser)->parse([
            'sender' => 'remocao@copart.com.br',
            'subject' => 'Checklist digital - 1146609',
            'body' => 'Segue anexo a checklist digital do veículo 1146609 - ESN4A20 - ALLIANZ SEGUROS S/A.',
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame('1146609', $result['vehicle_id']);
        $this->assertSame('ESN4A20', $result['vehicle_plate']);
    }

    public function test_it_rejects_when_subject_and_body_contain_different_ids(): void
    {
        $result = (new ChecklistEmailParser)->parse([
            'sender' => 'remocao@copart.com.br',
            'subject' => 'Checklist digital - 1146609',
            'body' => 'Segue anexo a checklist digital do veículo 9999999 - ESN4A20.',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertSame('vehicle_id_mismatch', $result['reason']);
    }

    public function test_it_rejects_an_untrusted_sender_or_invalid_subject(): void
    {
        $result = (new ChecklistEmailParser)->parse([
            'sender' => 'outro@example.com',
            'subject' => 'Checklist digital - 1146609',
            'body' => 'Veículo 1146609 - ESN4A20.',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertSame('untrusted_sender', $result['reason']);
    }

    public function test_it_extracts_vehicle_id_and_plate_from_new_copart_checklist_layout(): void
    {
        $result = (new ChecklistEmailParser)->parse([
            'sender' => 'remocao@copart.com.br',
            'subject' => 'Checklist digital - 1206838',
            'body' => <<<'TEXT'
Checklist Digital - Cod. 1206838
Prezado (a)
Segue anexo a checklist digital do veículo abaixo:
Código:
1206838
Placa:
CNZ8G85
Comitente:
ALLIANZ SEGUROS S/A
TEXT,
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame('1206838', $result['vehicle_id']);
        $this->assertSame('CNZ8G85', $result['vehicle_plate']);
    }

    public function test_it_extracts_vehicle_id_and_plate_from_new_copart_html_table_and_cod_subject(): void
    {
        $result = (new ChecklistEmailParser)->parse([
            'sender' => 'remocao@copart.com.br',
            'subject' => 'Checklist Digital - Cod. 1206838',
            'body' => '<table><tr><td>C&oacute;digo:</td><td>1206838</td></tr><tr><td>Placa:</td><td>CNZ-8G85</td></tr><tr><td>Comitente:</td><td>ALLIANZ SEGUROS S/A</td></tr></table>',
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame('1206838', $result['vehicle_id']);
        $this->assertSame('CNZ8G85', $result['vehicle_plate']);
    }

    public function test_it_rejects_id_mismatch_in_new_copart_checklist_layout(): void
    {
        $result = (new ChecklistEmailParser)->parse([
            'sender' => 'remocao@copart.com.br',
            'subject' => 'Checklist digital - 1206838',
            'body' => '<table><tr><td>Código:</td><td>9999999</td></tr><tr><td>Placa:</td><td>CNZ8G85</td></tr></table>',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertSame('vehicle_id_mismatch', $result['reason']);
    }
}
