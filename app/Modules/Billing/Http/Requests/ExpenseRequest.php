<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * EG1 (EGR-01): registro de un egreso. Que la cuenta sea de egreso y el proveedor esté activo lo
 * controla RegisterExpense. La fecha no puede ser futura (en la hora del condominio). Comprobante y
 * datos de factura, opcionales. RE5: la tarea (EGR-06) y la persona del personal (PER-10), opcionales;
 * que sean del condominio lo controla RegisterExpense.
 */
final class ExpenseRequest extends FormRequest
{
    public const int RECEIPT_MAX_KB = RegisterPaymentRequest::RECEIPT_MAX_KB;

    protected function prepareForValidation(): void
    {
        $text = fn (string $key): ?string => trim((string) $this->input($key)) ?: null;

        $this->merge([
            'amount' => str_replace(',', '.', trim((string) $this->input('amount'))),
            'description' => trim((string) $this->input('description')),
            'supplier_id' => $this->input('supplier_id') ?: null,
            'task_id' => $this->input('task_id') ?: null,
            'staff_member_id' => $this->input('staff_member_id') ?: null,
            'reference' => $text('reference'),
            'invoice_number' => $text('invoice_number'),
            'invoice_nit' => $text('invoice_nit'),
            'invoice_authorization' => $text('invoice_authorization'),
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
            'task_id' => ['nullable', 'integer'],
            'staff_member_id' => ['nullable', 'integer'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()->toDateString()],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'method' => ['required', Rule::enum(ExpenseMethod::class)],
            'treasury_id' => ['nullable', 'integer'],
            'fund_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:100'],
            'invoice_number' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'invoice_nit' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'invoice_authorization' => ['nullable', 'required_with:invoice_number', 'string', 'max:100', 'not_in:0'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.self::RECEIPT_MAX_KB],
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
            'task_id' => __('tarea'),
            'staff_member_id' => __('persona del personal'),
            'spent_on' => __('fecha'),
            'description' => __('detalle'),
            'amount' => __('monto'),
            'method' => __('forma de pago'),
            'treasury_id' => __('caja'),
            'fund_id' => __('fondo'),
            'reference' => __('referencia'),
            'invoice_number' => __('número de factura'),
            'invoice_nit' => __('NIT'),
            'invoice_authorization' => __('código de autorización o CUF'),
            'receipt' => __('comprobante'),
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
            'spent_on.before_or_equal' => __('La fecha no puede ser futura.'),
            'invoice_nit.regex' => __('El NIT lleva solo números.'),
            // RE7 (D-04): lo que pide el Registro de Compras del SIAT.
            'invoice_number.regex' => __('El número de factura lleva solo números, sin letras ni guiones.'),
            'invoice_authorization.required_with' => __('Con factura, el código de autorización o CUF es obligatorio.'),
            'invoice_authorization.not_in' => __('El código de autorización no puede ser 0.'),
        ];
    }

    /**
     * @return array{account_id: int, supplier_id: int|null, task_id: int|null, staff_member_id: int|null, spent_on: CarbonImmutable, description: string, amount: int, method: ExpenseMethod, treasury_id: int|null, fund_id: int|null, reference: string|null, invoice_number: string|null, invoice_nit: string|null, invoice_authorization: string|null, receipt: UploadedFile|null, receipt_name: string|null}
     */
    public function expenseData(): array
    {
        $receipt = $this->file('receipt');
        $text = fn (string $key): ?string => is_string($this->input($key)) ? $this->input($key) : null;

        return [
            'account_id' => $this->integer('account_id'),
            'supplier_id' => $this->filled('supplier_id') ? $this->integer('supplier_id') : null,
            'task_id' => $this->filled('task_id') ? $this->integer('task_id') : null,
            'staff_member_id' => $this->filled('staff_member_id') ? $this->integer('staff_member_id') : null,
            'spent_on' => CarbonImmutable::createFromFormat('!Y-m-d', $this->string('spent_on')->toString()) ?: $this->today(),
            'description' => $this->string('description')->toString(),
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'method' => ExpenseMethod::from($this->string('method')->toString()),
            'treasury_id' => $this->filled('treasury_id') ? $this->integer('treasury_id') : null,
            'fund_id' => $this->filled('fund_id') ? $this->integer('fund_id') : null,
            'reference' => $text('reference'),
            'invoice_number' => $text('invoice_number'),
            'invoice_nit' => $text('invoice_nit'),
            'invoice_authorization' => $text('invoice_authorization'),
            'receipt' => $receipt instanceof UploadedFile ? $receipt : null,
            'receipt_name' => $receipt instanceof UploadedFile ? $receipt->getClientOriginalName() : null,
        ];
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->startOfDay();
    }
}
