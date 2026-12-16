<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Enums\UnitType;

/**
 * Normaliza los datos de una vivienda que comparten el alta y la edición.
 *
 * @internal
 */
final class UnitData
{
    /**
     * @param  array{code: string, block?: string|null, floor?: string|null, type: string, aliquot?: string|float|int|null, area_m2?: string|float|int|null, is_active?: bool}  $data
     * @return array{code: string, block: string|null, floor: string|null, type: UnitType, aliquot: string|null, area_m2: string|null, is_active: bool}
     */
    public static function from(array $data): array
    {
        return [
            'code' => mb_strtoupper(trim($data['code'])),
            'block' => self::text($data['block'] ?? null),
            'floor' => self::text($data['floor'] ?? null),
            'type' => UnitType::from($data['type']),
            'aliquot' => self::number($data['aliquot'] ?? null),
            'area_m2' => self::number($data['area_m2'] ?? null),
            'is_active' => $data['is_active'] ?? true,
        ];
    }

    private static function text(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }

    private static function number(string|float|int|null $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
