<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\AccountRate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * E3 (BIL-02): guarda la tarifa de una cuenta desde un mes. Si ya hay una versión para ese mes, la
 * reemplaza; si no, crea una nueva, que vale hasta la siguiente. Los ajustes por vivienda quedan
 * exactamente como llegan (los que no vienen se quitan).
 *
 * Los cargos ya generados no cambian: copian su monto al generarse (F2).
 */
final class SaveAccountRate
{
    /**
     * @param  array{effective_from: CarbonImmutable, method: RateMethod, amount: int|null, amounts_by_type: array<string, int>|null, overrides: array<int, int>}  $data
     */
    public function handle(Account $account, array $data): AccountRate
    {
        return DB::transaction(function () use ($account, $data): AccountRate {
            $byType = $data['method'] === RateMethod::ByType;

            $rate = AccountRate::query()->firstOrNew([
                'account_id' => $account->id,
                'effective_from' => $data['effective_from']->toDateString(),
            ]);
            $rate->fill([
                'method' => $data['method'],
                'amount' => $byType ? null : $data['amount'],
                'amounts_by_type' => $byType ? $data['amounts_by_type'] : null,
            ]);
            $rate->setRelation('account', $account);
            $rate->save();

            $this->syncOverrides($rate, $data['overrides']);

            return $rate;
        });
    }

    /**
     * Uno por uno (no en bloque), para que cada ajuste quede en la auditoría.
     *
     * @param  array<int, int>  $overrides  unit_id => centavos
     */
    private function syncOverrides(AccountRate $rate, array $overrides): void
    {
        foreach ($rate->overrides()->get() as $existing) {
            $existing->setRelation('rate', $rate);

            if (! array_key_exists($existing->unit_id, $overrides)) {
                $existing->delete();

                continue;
            }

            $existing->update(['amount' => $overrides[$existing->unit_id]]);
            unset($overrides[$existing->unit_id]);
        }

        foreach ($overrides as $unitId => $amount) {
            $override = $rate->overrides()->make(['unit_id' => $unitId, 'amount' => $amount]);
            $override->setRelation('rate', $rate);
            $override->save();
        }
    }
}
