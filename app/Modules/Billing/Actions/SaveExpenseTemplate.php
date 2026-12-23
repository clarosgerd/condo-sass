<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Staff\Actions\ListCondominiumStaff;
use Illuminate\Validation\ValidationException;

/**
 * EG2 (EGR-04): crea o cambia un gasto fijo. La cuenta tiene que ser de egreso y estar activa; el
 * proveedor, si va, activo (al dejarlo como estaba, se acepta aunque se haya desactivado después).
 * RE5 (PER-10): el sueldo de una persona del personal activo del condominio (lo mismo: si queda
 * como estaba, se acepta aunque ya no esté activa).
 */
final class SaveExpenseTemplate
{
    public function __construct(private readonly ListCondominiumStaff $staff) {}

    /**
     * @param  array{account_id: int, supplier_id: int|null, staff_member_id: int|null, description: string, amount: int, method: ExpenseMethod, day: int, is_active: bool}  $data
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

        $staffId = $data['staff_member_id'];

        if ($staffId !== null && ! array_key_exists($staffId, $this->staff->handle(activeOnly: true, keep: $template?->staff_member_id))) {
            throw ValidationException::withMessages(['staff_member_id' => __('Elegí una persona activa del personal del condominio.')]);
        }

        $template ??= new ExpenseTemplate;
        $template->fill($data)->save();

        return $template;
    }
}
