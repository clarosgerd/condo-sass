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

    /**
     * 836000 → "Bs. 8.360,00": como lo muestra el frente (lib/format.ts), para los PDF. Otra moneda
     * va con su código: "USD 8.360,00".
     */
    public static function format(int $minor, string $currency = 'BOB'): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        $whole = number_format(intdiv($minor, 100), 0, ',', '.');
        $cents = str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);

        return ($currency === 'BOB' ? 'Bs.' : $currency).' '.$sign.$whole.','.$cents;
    }

    /** 125050 → "1250.50", para un campo de formulario. */
    public static function toInput(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
