<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Billing\Models\Supplier;
use Illuminate\Validation\ValidationException;

/**
 * EG2 (EGR-04): crea o cambia un gasto fijo. La cuenta tiene que ser de egreso y estar activa; el
 * proveedor, si va, activo (al dejarlo como estaba, se acepta aunque se haya desactivado después).
 */
final class SaveExpenseTemplate
{
    /**
     * @param  array{account_id: int, supplier_id: int|null, description: string, amount: int, method: ExpenseMethod, day: int, is_active: bool}  $data
     */
    public function handle(array $data, ?ExpenseTemplate $template = null): ExpenseTemplate
    {
        $account = Account::query()->find($data['account_id']);

        if ($account === null || $account->type !== AccountType::Expense || (! $account->is_active && $account->id !== $template?->account_id)) {
            throw ValidationException::withMessages(['account_id' => __('Elegí una cuenta de egreso activa.')]);
        }

        $supplierId = $data['supplier_id'];

        $supplier = $supplierId === null ? null : Supplier::query()->find($supplierId);

        if ($supplierId !== null && ($supplier === null || (! $supplier->is_active && $supplier->id !== $template?->supplier_id))) {
            throw ValidationException::withMessages(['supplier_id' => __('Elegí un proveedor activo.')]);
        }

        $template ??= new ExpenseTemplate;
        $template->fill($data)->save();

        return $template;
    }
}
