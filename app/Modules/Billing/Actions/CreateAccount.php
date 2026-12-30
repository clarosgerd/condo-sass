<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;

/**
 * E1 (BIL-01): alta de una cuenta en el condominio activo. Nunca es de sistema.
 */
final class CreateAccount
{
    /**
     * @param  array{code: string, name: string, type: string, is_active?: bool, due_day?: int, is_ordinary?: bool, service_type?: string|null}  $data
     */
    public function handle(array $data): Account
    {
        // PL2: solo una cuenta de ingreso es de cuota ordinaria.
        if ($data['type'] !== AccountType::Income->value) {
            $data['is_ordinary'] = false;
            // SP5: solo una de ingreso cobra un servicio.
            $data['service_type'] = null;
        }

        return Account::query()->create($data);
    }
}
