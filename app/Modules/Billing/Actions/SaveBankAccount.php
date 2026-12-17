<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankAccount;

/**
 * G3: guarda la cuenta bancaria del condominio (una sola), la que ven los residentes para pagar.
 */
final class SaveBankAccount
{
    /**
     * @param  array{bank_name: string, account_type: string|null, account_number: string, holder_name: string, holder_document: string|null, instructions: string|null}  $data
     */
    public function handle(array $data): BankAccount
    {
        $account = BankAccount::query()->firstOrNew();
        $account->fill($data)->save();

        return $account;
    }
}
