<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Money\Money;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * F3: alta de un cargo individual. Que la unidad reciba cargos y la cuenta esté activa lo controla
 * CreateCharge. Sin vencimiento, vence el día de la cuenta en el mes del cargo, o hoy si ese día ya
 * pasó (un cargo nuevo no nace vencido).
 */
final class ChargeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'concept' => trim((string) $this->input('concept')),
            'amount' => str_replace(',', '.', trim((string) $this->input('amount'))),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('condominium_id', app(TenantContext::class)->idOrFail())],
            'unit_id' => ['required', 'integer'],
            'concept' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'period' => ['required', 'date_format:Y-m'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'account_id' => __('cuenta'),
            'unit_id' => __('unidad'),
            'concept' => __('concepto'),
            'amount' => __('monto'),
            'period' => __('mes'),
            'due_date' => __('vencimiento'),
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

    public function account(): Account
    {
        return Account::query()->findOrFail($this->integer('account_id'));
    }

    /**
     * @return array{unit_id: int, concept: string, amount: int, period: CarbonImmutable, due_date: CarbonImmutable}
     */
    public function chargeData(Account $account): array
    {
        $period = CarbonImmutable::parse($this->string('period')->toString().'-01');
        $today = CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->startOfDay();
        $due = $this->filled('due_date')
            ? CarbonImmutable::parse($this->string('due_date')->toString())
            : CarbonImmutable::parse(max($account->dueDateFor($period)->toDateString(), $today->toDateString()));

        return [
            'unit_id' => $this->integer('unit_id'),
            'concept' => $this->string('concept')->toString(),
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'period' => $period,
            'due_date' => $due,
        ];
    }
}
