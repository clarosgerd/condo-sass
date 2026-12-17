<?php

declare(strict_types=1);

namespace App\Shared\Money;

/**
 * Montos: se guardan en unidad menor (centavos) como enteros, nunca como float.
 */
final class Money
{
    /** Formato de un monto tipeado: hasta 9 enteros y 2 decimales, con punto. */
    public const string INPUT_PATTERN = '/^\d{1,9}(\.\d{1,2})?$/';

    /** "1250.5" → 125050, sin pasar por float. */
    public static function toMinor(string $amount): int
    {
        [$whole, $cents] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($cents, 0, 2), 2, '0');
    }

    /** 125050 → "1250.50", para un campo de formulario. */
    public static function toInput(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
