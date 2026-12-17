<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\LateFeeType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\LateFeeRule;
use Illuminate\Validation\ValidationException;

/**
 * H2: crea o cambia la regla de mora de una cuenta. Las dos cuentas son de ingreso y distintas; la
 * de multas no puede tener ella misma una regla (las multas no generan multas). Un cambio vale para
 * lo que se aplique de ahí en adelante: las multas ya cargadas no se tocan.
 */
final class SaveLateFeeRule
{
    /**
     * @param  array{fee_account_id: int, grace_days: int, type: LateFeeType, value: int, is_active: bool}  $data
     */
    public function handle(Account $account, array $data): LateFeeRule
    {
        $fee = Account::query()->find($data['fee_account_id']);

        if ($account->type !== AccountType::Income) {
            throw ValidationException::withMessages(['account' => __('Solo las cuentas de ingreso generan mora.')]);
        }

        if ($fee === null || $fee->type !== AccountType::Income || ! $fee->is_active || $fee->is($account)) {
            throw ValidationException::withMessages(['fee_account_id' => __('Elegí otra cuenta de ingreso activa para cargar las multas.')]);
        }

        if (LateFeeRule::query()->where('account_id', $fee->id)->exists()) {
            throw ValidationException::withMessages(['fee_account_id' => __(':code tiene su propia regla de mora: las multas no generan multas.', ['code' => $fee->code])]);
        }

        if (LateFeeRule::query()->where('fee_account_id', $account->id)->exists()) {
            throw ValidationException::withMessages(['account' => __(':code es la cuenta de multas de otra regla.', ['code' => $account->code])]);
        }

        $rule = LateFeeRule::query()->firstOrNew(['account_id' => $account->id]);
        $rule->fill([...$data, 'type' => $data['type']])->save();

        return $rule;
    }
}
