<?php

namespace App\Enums;

enum AnttCargoTypeEnum: string
{
    case GranelSolido = '01';
    case GranelLiquido = '02';
    case Frigorificada = '03';
    case Conteinerizada = '04';
    case CargaGeral = '05';
    case Neogranel = '06';
    case PerigosaGranelSolido = '07';
    case PerigosaGranelLiquido = '08';
    case PerigosaFrigorificada = '09';
    case PerigosaConteinerizada = '10';
    case PerigosaCargaGeral = '11';
    case GranelPressurizada = '12';

    public function label(): string
    {
        return match ($this) {
            self::GranelSolido => 'Granel sólido',
            self::GranelLiquido => 'Granel líquido',
            self::Frigorificada => 'Frigorificada ou aquecida',
            self::Conteinerizada => 'Conteinerizada',
            self::CargaGeral => 'Carga geral',
            self::Neogranel => 'Neogranel',
            self::PerigosaGranelSolido => 'Perigosa (granel sólido)',
            self::PerigosaGranelLiquido => 'Perigosa (granel líquido)',
            self::PerigosaFrigorificada => 'Perigosa (frigorificada ou aquecida)',
            self::PerigosaConteinerizada => 'Perigosa (conteinerizada)',
            self::PerigosaCargaGeral => 'Perigosa (carga geral)',
            self::GranelPressurizada => 'Carga granel pressurizada',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->value.' · '.$case->label(),
            ],
            self::cases(),
        );
    }
}
