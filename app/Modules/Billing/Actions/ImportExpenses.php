<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\ExpenseImportColumns;
use App\Modules\Billing\Support\ExpenseImportResult;
use App\Shared\Import\Cells;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * EG2 (EGR-05): carga egresos por plantilla en el condominio activo. Cada fila se valida y se
 * registra por separado (con RegisterExpense, como uno cargado a mano): las válidas quedan, las
 * inválidas vuelven con su motivo.
 *
 * La cuenta va por código y tiene que ser de egreso y estar activa; el proveedor, por nombre, y
 * tiene que existir y estar activo (no se crea solo: un nombre mal escrito sería otro proveedor).
 *
 * Un egreso no tiene una clave propia, así que volver a subir el mismo archivo duplicaría: una fila
 * igual (fecha, cuenta, monto y detalle) a un egreso registrado, o a otra fila del archivo, vuelve
 * con error.
 */
final class ImportExpenses
{
    public function __construct(private readonly RegisterExpense $register) {}

    /**
     * @param  list<array{row: int, values: array<string, mixed>}>  $rows
     */
    public function handle(array $rows, CarbonImmutable $today, ?int $recordedBy = null): ExpenseImportResult
    {
        $result = new ExpenseImportResult;
        $accounts = Account::query()->get(['id', 'code', 'type', 'is_active'])->keyBy('code');
        $suppliers = Supplier::query()->where('is_active', true)->get(['id', 'name'])->keyBy(fn (Supplier $supplier) => mb_strtolower($supplier->name));
        /** @var array<string, int> $seen clave del egreso => fila donde apareció */
        $seen = [];

        foreach ($rows as ['row' => $row, 'values' => $raw]) {
            $values = $this->normalize($raw);
            $validator = Validator::make($values, $this->rules($today), $this->messages(), $this->attributes());

            if ($validator->fails()) {
                $result->fail($row, $raw, array_values($validator->errors()->all()));

                continue;
            }

            $errors = [];
            $account = $accounts->get((string) $values['account']);

            if ($account === null || $account->type !== AccountType::Expense || ! $account->is_active) {
                $errors[] = __('No hay una cuenta de egreso activa con el código :code.', ['code' => $values['account']]);
            }

            $supplier = null;

            if ($values['supplier'] !== null) {
                $supplier = $suppliers->get(mb_strtolower($values['supplier']));

                if ($supplier === null) {
                    $errors[] = __('No hay un proveedor activo «:name»: cargalo en Proveedores o dejá la celda vacía.', ['name' => $values['supplier']]);
                }
            }

            if ($errors !== [] || $account === null) {
                $result->fail($row, $raw, $errors);

                continue;
            }

            $amount = Money::toMinor((string) $values['amount']);
            $key = implode('|', [$values['spent_on'], $account->id, $amount, mb_strtolower((string) $values['description'])]);

            if (isset($seen[$key])) {
                $result->fail($row, $raw, [__('Es igual a la fila :row.', ['row' => $seen[$key]])]);

                continue;
            }

            $existing = Expense::query()->whereNull('voided_at')
                ->where('spent_on', $values['spent_on'])->where('account_id', $account->id)->where('amount', $amount)
                ->whereRaw('lower(description) = ?', [mb_strtolower((string) $values['description'])])
                ->first();

            if ($existing !== null) {
                $result->fail($row, $raw, [__('Ya está registrado: :number.', ['number' => $existing->label()])]);

                continue;
            }

            $seen[$key] = $row;

            try {
                $this->register->handle([
                    'account_id' => $account->id,
                    'supplier_id' => $supplier?->id,
                    'spent_on' => CarbonImmutable::createFromFormat('!Y-m-d', (string) $values['spent_on']) ?: $today,
                    'description' => (string) $values['description'],
                    'amount' => $amount,
                    'method' => ExpenseMethod::from((string) $values['method']),
                    'reference' => $values['reference'],
                    'invoice_number' => $values['invoice_number'],
                    'invoice_nit' => $values['invoice_nit'],
                    'invoice_authorization' => $values['invoice_authorization'],
                ], $recordedBy);
            } catch (ValidationException $e) {
                $result->fail($row, $raw, array_values(array_map('strval', collect($e->errors())->flatten()->all())));

                continue;
            }

            $result->created++;
            $result->amount += $amount;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{spent_on: string|null, account: string|null, description: string|null, amount: string|null, method: string|null, supplier: string|null, reference: string|null, invoice_number: string|null, invoice_nit: string|null, invoice_authorization: string|null}
     */
    private function normalize(array $raw): array
    {
        $text = fn (string $key): ?string => Cells::text($raw[$key] ?? null);
        $account = $text('account');
        $amount = $text('amount');

        return [
            'spent_on' => Cells::date($raw['spent_on'] ?? null),
            'account' => $account === null ? null : mb_strtoupper($account),
            'description' => $text('description'),
            'amount' => $amount === null ? null : str_replace(',', '.', $amount),
            'method' => ExpenseImportColumns::method($text('method')),
            'supplier' => $text('supplier'),
            'reference' => $text('reference'),
            'invoice_number' => $text('invoice_number'),
            'invoice_nit' => $text('invoice_nit'),
            'invoice_authorization' => $text('invoice_authorization'),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(CarbonImmutable $today): array
    {
        return [
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()],
            'account' => ['required', 'string', 'max:10'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'method' => ['required', Rule::enum(ExpenseMethod::class)],
            'supplier' => ['nullable', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:100'],
            'invoice_number' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'invoice_nit' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'invoice_authorization' => ['nullable', 'required_with:invoice_number', 'string', 'max:100', 'not_in:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'spent_on.date_format' => __('La fecha tiene que ser una fecha, como 05/12/2026.'),
            'spent_on.before_or_equal' => __('La fecha no puede ser futura.'),
            'amount.regex' => __('Un monto como 150 o 150.50.'),
            'amount.not_regex' => __('El monto tiene que ser mayor que cero.'),
            'method.enum' => __('La forma de pago tiene que ser Efectivo, Transferencia, Cheque o QR.'),
            'invoice_nit.regex' => __('El NIT lleva solo números.'),
            // RE7 (D-04): lo que pide el Registro de Compras del SIAT.
            'invoice_number.regex' => __('El número de factura lleva solo números, sin letras ni guiones.'),
            'invoice_authorization.required_with' => __('Con factura, el código de autorización o CUF es obligatorio.'),
            'invoice_authorization.not_in' => __('El código de autorización no puede ser 0.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return array_map(fn (string $label) => mb_strtolower($label), ExpenseImportColumns::COLUMNS);
    }
}
