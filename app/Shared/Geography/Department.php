<?php

declare(strict_types=1);

namespace App\Shared\Geography;

/**
 * SC1 (doc 23): los departamentos de Bolivia. Es la ciudad de un condominio y la zona que atiende
 * una empresa de servicios; las que atienden todo el país (YPFB) van como nacionales, fuera de esta
 * lista.
 */
enum Department: string
{
    case LaPaz = 'LPZ';
    case Cochabamba = 'CBBA';
    case SantaCruz = 'SCZ';
    case Oruro = 'ORU';
    case Potosi = 'PTS';
    case Chuquisaca = 'CHQ';
    case Tarija = 'TJA';
    case Beni = 'BEN';
    case Pando = 'PND';

    /** El código de una empresa que atiende todo el país. */
    public const string NATIONAL = 'NATIONAL';

    public function label(): string
    {
        return match ($this) {
            self::LaPaz => 'La Paz',
            self::Cochabamba => 'Cochabamba',
            self::SantaCruz => 'Santa Cruz',
            self::Oruro => 'Oruro',
            self::Potosi => 'Potosí',
            self::Chuquisaca => 'Chuquisaca',
            self::Tarija => 'Tarija',
            self::Beni => 'Beni',
            self::Pando => 'Pando',
        };
    }

    /**
     * Para un select: código y nombre, en el orden de la lista.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $department): array => ['value' => $department->value, 'label' => $department->label()], self::cases());
    }
}
