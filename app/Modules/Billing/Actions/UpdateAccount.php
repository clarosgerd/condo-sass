<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;

/**
 * E1 (BIL-01): cambio de una cuenta. En las de sistema solo cambian el nombre y el día de vencimiento
 * (F2): el código, el tipo y el estado quedan fijos aunque lleguen en los datos.
 */
final class UpdateAccount
{
    /**
     * @param  array{code?: string, name: string, type?: string, is_active?: bool, due_day?: int, is_ordinary?: bool, service_type?: string|null}  $data
     */
    public function handle(Account $account, array $data): Account
    {
        if ($account->is_system) {
            $data = array_intersect_key($data, array_flip(['name', 'due_day', 'is_ordinary']));
        }

        // PL2: solo una cuenta de ingreso es de cuota ordinaria.
        if (($data['type'] ?? $account->type->value) !== AccountType::Income->value) {
            $data['is_ordinary'] = false;
            // SP5: solo una de ingreso cobra un servicio.
            $data['service_type'] = null;
        }

        $account->update($data);

        return $account;
    }
}
