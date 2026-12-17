<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Exceptions\SystemAccountLocked;
use App\Modules\Billing\Models\Account;

/**
 * E1 (BIL-01): baja de una cuenta de cobranza (no confundir con Tenancy\Actions\DeleteAccount,
 * que es la cuenta de usuario). Las de sistema no se borran. Desde F2, una cuenta con cargos
 * tampoco: la clave foránea lo impide y hay que desactivarla.
 */
final class DeleteAccount
{
    public function handle(Account $account): void
    {
        if ($account->is_system) {
            throw new SystemAccountLocked($account->code);
        }

        $account->delete();
    }
}
