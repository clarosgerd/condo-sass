<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\ExpenseMethod;
use App\Shared\Money\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * EG2: alta y edición de un gasto fijo. Que la cuenta sea de egreso y el proveedor esté activo lo
 * controla SaveExpenseTemplate.
 */
final class ExpenseTemplateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => str_replace(',', '.', trim((string) $this->input('amount'))),
            'description' => trim((string) $this->input('description')),
            'supplier_id' => $this->input('supplier_id') ?: null,
            'staff_member_id' => $this->input('staff_member_id') ?: null,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer'],
            'supplier_id' => ['nullable', 'integer'],
            'staff_member_id' => ['nullable', 'integer'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'method' => ['required', Rule::enum(ExpenseMethod::class)],
            'day' => ['required', 'integer', 'between:1,31'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'account_id' => __('cuenta'),
            'supplier_id' => __('proveedor'),
            'staff_member_id' => __('persona del personal'),
            'description' => __('detalle'),
            'amount' => __('monto'),
            'method' => __('forma de pago'),
            'day' => __('día del mes'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => __('Un monto como 150 o 150.50.'),
            'amount.not_regex' => __('El monto tiene que ser mayor que cero.'),
        ];
    }

    /**
     * @return array{account_id: int, supplier_id: int|null, staff_member_id: int|null, description: string, amount: int, method: ExpenseMethod, day: int, is_active: bool}
     */
    public function templateData(): array
    {
        return [
            'account_id' => $this->integer('account_id'),
            'supplier_id' => $this->filled('supplier_id') ? $this->integer('supplier_id') : null,
            'staff_member_id' => $this->filled('staff_member_id') ? $this->integer('staff_member_id') : null,
            'description' => $this->string('description')->toString(),
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'method' => ExpenseMethod::from($this->string('method')->toString()),
            'day' => $this->integer('day'),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
