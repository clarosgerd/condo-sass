<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Supplier;

/**
 * EG1/EG2: opciones de los formularios de egresos y de gastos fijos (cuentas de egreso, proveedores
 * y formas de pago).
 *
 * @internal
 */
final class ExpenseOptions
{
    /**
     * Las cuentas de egreso (para cargar, solo las activas).
     *
     * @return list<array{value: int, label: string}>
     */
    public static function accounts(bool $onlyActive): array
    {
        return array_values(Account::query()
            ->where('type', AccountType::Expense)
            ->when($onlyActive, fn ($query) => $query->where('is_active', true))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Account $account) => ['value' => $account->id, 'label' => $account->code.' · '.$account->name])
            ->all());
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    public static function suppliers(bool $onlyActive): array
    {
        return array_values(Supplier::query()
            ->when($onlyActive, fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Supplier $supplier) => ['value' => $supplier->id, 'label' => $supplier->name])
            ->all());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function methods(): array
    {
        return array_map(fn (ExpenseMethod $method) => ['value' => $method->value, 'label' => $method->label()], ExpenseMethod::cases());
    }
}
