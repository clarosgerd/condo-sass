<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Staff\Actions\ListCondominiumStaff;
use App\Modules\Tasks\Actions\ListTaskOptions;

/**
 * EG1/EG2: opciones de los formularios de egresos y de gastos fijos (cuentas de egreso, proveedores
 * y formas de pago). RE5: las tareas (EGR-06) y el personal del condominio (PER-10).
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
     * RE5 (EGR-06): las tareas a las que se puede aplicar un egreso.
     *
     * @return list<array{value: int, label: string}>
     */
    public static function tasks(?int $keep = null): array
    {
        return app(ListTaskOptions::class)->handle($keep);
    }

    /**
     * RE5 (PER-10): el personal activo del condominio (más la persona que ya tenga el gasto).
     *
     * @return list<array{value: int, label: string}>
     */
    public static function staff(?int $keep = null): array
    {
        $staff = app(ListCondominiumStaff::class)->handle(activeOnly: true, keep: $keep);

        return array_map(fn (int $id): array => ['value' => $id, 'label' => $staff[$id]], array_keys($staff));
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function methods(): array
    {
        return array_map(fn (ExpenseMethod $method) => ['value' => $method->value, 'label' => $method->label()], ExpenseMethod::cases());
    }
}
