<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\RateMethod;

/**
 * E3: lo que le toca a cada vivienda según la tarifa, en centavos. La alícuota se reparte con
 * aritmética entera, redondeando al centavo; sin alícuota, la vivienda queda sin monto
 * (una excepción que la vista previa muestra).
 *
 * @internal
 */
final class RateCalculator
{
    /**
     * @param  array<string, int>|null  $amountsByType
     * @param  array{type: string, aliquot: string|null}  $unit
     */
    public static function amountFor(RateMethod $method, ?int $amount, ?array $amountsByType, array $unit, ?int $override = null): ?int
    {
        if ($override !== null) {
            return $override;
        }

        return match ($method) {
            RateMethod::Fixed => $amount,
            RateMethod::ByType => $amountsByType[$unit['type']] ?? null,
            RateMethod::Aliquot => $amount === null || $unit['aliquot'] === null
                ? null
                : self::share($amount, $unit['aliquot']),
        };
    }

    /**
     * total × alícuota / 100, al centavo (medio hacia arriba), sin float. La alícuota llega como
     * texto con hasta 5 decimales ("12.50000") y se escala a entero: 100 % = 10.000.000. Con el
     * tope de los montos (9 dígitos enteros) el producto entra en 64 bits.
     */
    public static function share(int $total, string $aliquot): int
    {
        [$whole, $decimals] = array_pad(explode('.', $aliquot, 2), 2, '');
        $scaled = (int) $whole * 100_000 + (int) str_pad(substr($decimals, 0, 5), 5, '0');

        return intdiv($total * $scaled + 5_000_000, 10_000_000);
    }
}
