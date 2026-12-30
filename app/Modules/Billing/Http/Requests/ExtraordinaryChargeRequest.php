<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Shared\Money\Money;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PL1: emitir una cuota extraordinaria. Que la cuenta sea de ingreso y esté activa, el mes permitido y
 * la fecha límite desde hoy lo controla IssueExtraordinaryCharges.
 */
final class ExtraordinaryChargeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'concept' => preg_replace('/\s+/u', ' ', trim((string) $this->input('concept'))),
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
            'concept' => ['required', 'string', 'min:3', 'max:120'],
            'period' => ['required', 'date_format:Y-m'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', Rule::in([RateMethod::Fixed->value, RateMethod::Aliquot->value])],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'account_id' => __('cuenta'),
            'concept' => __('concepto'),
            'period' => __('mes'),
            'due_date' => __('fecha límite'),
            'method' => __('cálculo'),
            'amount' => __('monto'),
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
     * @return array{concept: string, period: CarbonImmutable, due_date: CarbonImmutable, method: RateMethod, amount: int}
     */
    public function issueData(): array
    {
        return [
            'concept' => $this->string('concept')->toString(),
            'period' => CarbonImmutable::parse($this->string('period')->toString().'-01'),
            'due_date' => CarbonImmutable::parse($this->string('due_date')->toString()),
            'method' => RateMethod::from($this->string('method')->toString()),
            'amount' => Money::toMinor($this->string('amount')->toString()),
        ];
    }
}
