<?php

declare(strict_types=1);

use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Support\RateCalculator;

/*
 * E3: lo que le toca a cada vivienda, en centavos y sin float.
 */

it('reparte por alícuota al centavo, medio hacia arriba', function (int $total, string $aliquot, int $expected) {
    expect(RateCalculator::share($total, $aliquot))->toBe($expected);
})->with([
    'parejo' => [400_000, '12.50000', 50_000],
    'redondea arriba' => [100_000, '33.33350', 33_334],
    'redondea abajo' => [100_000, '33.33349', 33_333],
    'medio centavo sube' => [1, '50.00000', 1],
    'sin decimales' => [836_000, '10', 83_600],
    'pocos decimales' => [836_000, '1.5', 12_540],
    'tope de montos' => [99_999_999_999, '100.00000', 99_999_999_999],
]);

it('calcula según la forma de la tarifa y respeta el ajuste', function () {
    $dwelling = ['type' => 'dwelling', 'aliquot' => '12.50000'];
    $shop = ['type' => 'commercial', 'aliquot' => null];

    expect(RateCalculator::amountFor(RateMethod::Fixed, 15_000, null, $dwelling))->toBe(15_000)
        ->and(RateCalculator::amountFor(RateMethod::Aliquot, 400_000, null, $dwelling))->toBe(50_000)
        ->and(RateCalculator::amountFor(RateMethod::Aliquot, 400_000, null, $shop))->toBeNull()
        ->and(RateCalculator::amountFor(RateMethod::ByType, null, ['dwelling' => 20_000, 'commercial' => 35_000], $shop))->toBe(35_000)
        ->and(RateCalculator::amountFor(RateMethod::ByType, null, ['dwelling' => 20_000], $shop))->toBeNull()
        ->and(RateCalculator::amountFor(RateMethod::Aliquot, 400_000, null, $shop, 9_900))->toBe(9_900);
});
