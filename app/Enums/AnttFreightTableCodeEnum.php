<?php

namespace App\Enums;

enum AnttFreightTableCodeEnum: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
    case D = 'D';

    public static function resolve(bool $composicao, bool $altoDesempenho): self
    {
        if ($composicao && ! $altoDesempenho) {
            return self::A;
        }

        if (! $composicao && ! $altoDesempenho) {
            return self::B;
        }

        if ($composicao && $altoDesempenho) {
            return self::C;
        }

        return self::D;
    }

    public function label(): string
    {
        return match ($this) {
            self::A => 'Tabela A (Lotação convencional · Composição veicular)',
            self::B => 'Tabela B (Lotação convencional · Veíc. automotor)',
            self::C => 'Tabela C (Alto desempenho · Composição veicular)',
            self::D => 'Tabela D (Alto desempenho · Veíc. automotor)',
        };
    }
}
