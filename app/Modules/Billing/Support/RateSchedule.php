<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\AccountRate;
use Carbon\CarbonImmutable;

/**
 * E3: qué versión de la tarifa vale en un mes y cuánto le toca a cada vivienda con ella.
 *
 * @internal
 */
final class RateSchedule
{
    /** La versión que vale en el mes: la última que empieza ese mes o antes. */
    public static function inEffect(Account $account, CarbonImmutable $month): ?AccountRate
    {
        return $account->rates()
            ->where('effective_from', '<=', $month->toDateString())
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Una fila por vivienda cobrable, con lo que le toca y si es un ajuste.
     *
     * @param  list<array{id: int, code: string, block: string|null, type: string, type_label: string, aliquot: string|null}>  $units
     * @return list<array{id: int, code: string, block: string|null, type: string, type_label: string, aliquot: string|null, calculated: int|null, override: int|null, amount: int|null}>
     */
    public static function rows(?AccountRate $rate, array $units): array
    {
        $overrides = $rate === null ? [] : $rate->overrides()->pluck('amount', 'unit_id')->all();

        return array_map(function (array $unit) use ($rate, $overrides): array {
            $calculated = $rate === null
                ? null
                : RateCalculator::amountFor($rate->method, $rate->amount, $rate->amounts_by_type, $unit);
            $override = isset($overrides[$unit['id']]) ? (int) $overrides[$unit['id']] : null;

            return [...$unit, 'calculated' => $calculated, 'override' => $override, 'amount' => $override ?? $calculated];
        }, $units);
    }
}
