<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Exceptions\AccountInUse;
use App\Modules\Billing\Exceptions\SystemAccountLocked;
use App\Modules\Billing\Models\Account;

/**
 * E1 (BIL-01): baja de una cuenta de cobranza (no confundir con Tenancy\Actions\DeleteAccount,
 * que es la cuenta de usuario). Las de sistema no se borran, ni las que ya tienen tarifas (E3) o
 * movimientos en el libro (F1; las claves foráneas también lo impiden): esas se desactivan.
 */
final class DeleteAccount
{
    public function handle(Account $account): void
    {
        if ($account->is_system) {
            throw new SystemAccountLocked($account->code);
        }

        if ($account->isInUse()) {
            throw new AccountInUse($account->code);
        }

        $account->delete();
    }
}
