<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Shared\Import\Cells;

/**
 * @internal F4: lecturas de medidor en milésimas (3 decimales), sin float. "1250,5" → 1250500.
 */
final class Reading
{
    /** Lectura de una celda en milésimas; null si está vacía; false si no es un número válido. */
    public static function parse(mixed $value): int|false|null
    {
        // Excel puede mandar 12.300000000001: se redondea a 3 decimales antes de leerlo como texto.
        if (is_float($value)) {
            $value = rtrim(rtrim(sprintf('%.3F', $value), '0'), '.');
        }

        $text = Cells::text($value);

        if ($text === null) {
            return null;
        }

        $text = str_replace(',', '.', $text);

        if (preg_match('/^\d{1,10}(\.\d{1,3})?$/', $text) !== 1) {
            return false;
        }

        [$whole, $decimals] = array_pad(explode('.', $text, 2), 2, '');

        return (int) $whole * 1000 + (int) str_pad($decimals, 3, '0');
    }

    /** 1250500 → "1250.500", como la guarda la base. */
    public static function format(int $thousandths): string
    {
        return intdiv($thousandths, 1000).'.'.str_pad((string) ($thousandths % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** Lo que se cobra por un consumo (en milésimas) a un precio por unidad (en centavos), redondeado. */
    public static function amountFor(int $consumption, int $unitPrice): int
    {
        return intdiv($consumption * $unitPrice + 500, 1000);
    }
}
