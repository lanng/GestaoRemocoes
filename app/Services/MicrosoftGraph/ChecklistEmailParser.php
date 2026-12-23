<?php

namespace App\Services\MicrosoftGraph;

use Illuminate\Support\Str;

class ChecklistEmailParser
{
    private const PLATE_PATTERN = '([A-Z]{3}-?[0-9][A-Z0-9][0-9]{2}|[A-Z]{3}-?[0-9]{4})';

    /**
     * @param  array{sender: string, subject: string, body: string}  $message
     * @return array{valid: bool, reason?: string, vehicle_id?: string, vehicle_plate?: string}
     */
    public function parse(array $message): array
    {
        if (strtolower(trim($message['sender'])) !== 'remocao@copart.com.br') {
            return ['valid' => false, 'reason' => 'untrusted_sender'];
        }

        if (! preg_match('/^\s*Checklist\s+digital\s*-\s*(?:C[oó]d\.?\s*)?(\d+)\s*$/iu', $message['subject'], $subjectMatches)) {
            return ['valid' => false, 'reason' => 'invalid_subject'];
        }

        $withoutTags = preg_replace('/<[^>]+>/', ' ', $message['body']) ?? strip_tags($message['body']);
        $body = html_entity_decode($withoutTags, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $body = Str::of($body)->replaceMatches('/\s+/', ' ')->trim()->toString();

        $extracted = $this->extractVehicleFromBody($body);

        if ($extracted === null) {
            return ['valid' => false, 'reason' => 'invalid_body'];
        }

        if ($subjectMatches[1] !== $extracted['vehicle_id']) {
            return ['valid' => false, 'reason' => 'vehicle_id_mismatch'];
        }

        return [
            'valid' => true,
            'vehicle_id' => $subjectMatches[1],
            'vehicle_plate' => strtoupper(str_replace('-', '', $extracted['vehicle_plate'])),
        ];
    }

    /**
     * @return array{vehicle_id: string, vehicle_plate: string}|null
     */
    private function extractVehicleFromBody(string $body): ?array
    {
        if (preg_match('/ve[ií]culo\s+(\d+)\s*-\s*'.self::PLATE_PATTERN.'/iu', $body, $matches)) {
            return [
                'vehicle_id' => $matches[1],
                'vehicle_plate' => $matches[2],
            ];
        }

        if (
            preg_match('/c[oó]digo\s*:\s*(\d+)/iu', $body, $idMatches)
            && preg_match('/placa\s*:\s*'.self::PLATE_PATTERN.'/iu', $body, $plateMatches)
        ) {
            return [
                'vehicle_id' => $idMatches[1],
                'vehicle_plate' => $plateMatches[1],
            ];
        }

        return null;
    }
}
