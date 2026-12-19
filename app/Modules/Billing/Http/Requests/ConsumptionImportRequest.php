<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\Account;
use App\Shared\Http\ImportFileRequest;
use App\Shared\Money\Money;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * F4: archivo de consumos, con la cuenta, el mes y el precio por unidad de consumo (opcional: hace
 * falta solo para las filas con lecturas).
 */
final class ConsumptionImportRequest extends ImportFileRequest
{
    protected function prepareForValidation(): void
    {
        $price = trim((string) $this->input('unit_price'));
        $this->merge(['unit_price' => $price === '' ? null : str_replace(',', '.', $price)]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('condominium_id', app(TenantContext::class)->idOrFail())],
            'period' => ['required', 'date_format:Y-m'],
            'unit_price' => ['nullable', 'regex:'.Money::INPUT_PATTERN],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), 'unit_price.regex' => __('Un precio como 8 o 8.50.')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['account_id' => __('cuenta'), 'period' => __('mes'), 'unit_price' => __('precio por unidad')];
    }

    public function account(): Account
    {
        return Account::query()->findOrFail($this->integer('account_id'));
    }

    public function period(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('period')->toString().'-01');
    }

    /** Centavos por unidad de consumo, o null si no se indicó. */
    public function unitPrice(): ?int
    {
        return $this->filled('unit_price') ? Money::toMinor($this->string('unit_price')->toString()) : null;
    }
}
