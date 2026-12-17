<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Account;

/**
 * E1 (BIL-01): cambio de una cuenta. En las de sistema solo cambia el nombre: el código, el tipo y
 * el estado quedan fijos aunque lleguen en los datos.
 */
final class UpdateAccount
{
    /**
     * @param  array{code?: string, name: string, type?: string, is_active?: bool}  $data
     */
    public function handle(Account $account, array $data): Account
    {
        if ($account->is_system) {
            $data = ['name' => $data['name']];
        }

        $account->update($data);

        return $account;
    }
}
