<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\TreasuryKind;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\BankFees;
use App\Modules\Billing\Support\SystemAccounts;
use Illuminate\Validation\ValidationException;

/**
 * CO3 (CON-06, D-08): la administración ajusta la regla de los gastos bancarios de una cuenta: la
 * cuenta de egreso (sin elegir, «Gastos bancarios») y las palabras que los reconocen. Sin palabras, la
 * regla queda apagada. Vale para los extractos que se importen desde ahora.
 */
final class SaveBankFeeRule
{
    public function handle(Treasury $treasury, ?int $accountId, string $words): Treasury
    {
        if ($treasury->kind !== TreasuryKind::Bank) {
            throw ValidationException::withMessages(['words' => __('Los gastos bancarios son de una cuenta bancaria.')]);
        }

        if ($accountId !== null && ! Account::query()->whereKey($accountId)->where('type', AccountType::Expense)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['account_id' => __('Elegí una cuenta de egreso activa.')]);
        }

        // «Gastos bancarios» es la de siempre: elegirla es no elegir.
        if ($accountId !== null && Account::query()->whereKey($accountId)->value('code') === SystemAccounts::BANK_FEES) {
            $accountId = null;
        }

        $treasury->forceFill(['bank_fee_account_id' => $accountId, 'bank_fee_words' => BankFees::parse($words)])->save();

        return $treasury;
    }
}
