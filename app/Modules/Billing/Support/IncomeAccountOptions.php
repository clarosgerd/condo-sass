<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;

/**
 * @internal Cuentas de ingreso para los selectores de cargos (F2, F3): las de sistema primero.
 */
final class IncomeAccountOptions
{
    /**
     * @return list<array{value: int, label: string}>
     */
    public static function get(bool $onlyActive): array
    {
        return array_values(Account::query()
            ->where('type', AccountType::Income)
            ->when($onlyActive, fn ($query) => $query->where('is_active', true))
            ->orderByDesc('is_system')->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Account $account) => ['value' => $account->id, 'label' => $account->code.' · '.$account->name])
            ->all());
    }
}
