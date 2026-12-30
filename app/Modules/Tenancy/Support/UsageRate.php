<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

/**
 * PL2: el porcentaje del cobro por uso, guardado en puntos básicos (300 = 3 %), como lo escribe y lo
 * lee una persona.
 *
 * @internal
 */
final class UsageRate
{
    /** SP1 (doc 22): el porcentaje va de 1 % a 3 %. */
    public const int MIN = 100;

    public const int MAX = 300;

    /** Lo que acepta el formulario: de 1 a 3, con hasta dos decimales, con punto o coma. */
    public const string INPUT_PATTERN = '/^(3([.,]0{1,2})?|[12]([.,]\d{1,2})?)$/';

    /** "2,5" → 250. */
    public static function fromInput(string $value): int
    {
        [$whole, $decimals] = array_pad(explode('.', str_replace(',', '.', trim($value)), 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($decimals, 0, 2), 2, '0');
    }

    /** 250 → "2.5": el valor del campo. */
    public static function toInput(int $rate): string
    {
        $text = sprintf('%d.%02d', intdiv($rate, 100), $rate % 100);

        return rtrim(rtrim($text, '0'), '.');
    }

    /** 250 → "2,5 %". */
    public static function label(int $rate): string
    {
        return str_replace('.', ',', self::toInput($rate)).' %';
    }

    /** Lo que le toca a una base en centavos, redondeado al centavo (medio hacia arriba), sin float. */
    public static function apply(int $base, int $rate): int
    {
        return intdiv($base * $rate + 5_000, 10_000);
    }
}
