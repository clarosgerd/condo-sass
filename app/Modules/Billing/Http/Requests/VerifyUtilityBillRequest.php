<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Shared\Money\Money;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * SP6: los datos de una factura revisados por la administración. El cargo es el monto de la
 * factura; las lecturas son opcionales (las dos o ninguna, lo controla ImportConsumption).
 */
final class VerifyUtilityBillRequest extends FormRequest
{
    private const string READING = '/^\d{1,10}(\.\d{1,3})?$/';

    protected function prepareForValidation(): void
    {
        $clean = fn (string $key): ?string => ($value = trim((string) $this->input($key))) === '' ? null : str_replace(',', '.', $value);

        $this->merge([
            'previous' => $clean('previous'),
            'current' => $clean('current'),
            'amount' => $clean('amount'),
            'supply_number' => ($supply = trim((string) $this->input('supply_number'))) === '' ? null : $supply,
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        $condominiumId = app(TenantContext::class)->idOrFail();

        return [
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('condominium_id', $condominiumId)->whereNotNull('service_type')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('condominium_id', $condominiumId)],
            'period' => ['required', 'date_format:Y-m'],
            'previous' => ['nullable', 'regex:'.self::READING],
            'current' => ['nullable', 'regex:'.self::READING],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN],
            'supply_number' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => __('Un monto como 120 o 120.50.'),
            'previous.regex' => __('Una lectura como 1250 o 1250.5.'),
            'current.regex' => __('Una lectura como 1250 o 1250.5.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['account_id' => __('cuenta'), 'unit_id' => __('vivienda'), 'period' => __('mes'), 'amount' => __('monto'), 'previous' => __('lectura anterior'), 'current' => __('lectura actual')];
    }

    /**
     * @return array{account_id: int, unit_id: int, period: CarbonImmutable, previous: string|null, current: string|null, amount: string, supply_number: string|null}
     */
    public function bill(): array
    {
        $string = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->toString() : null;

        return [
            'account_id' => $this->integer('account_id'),
            'unit_id' => $this->integer('unit_id'),
            'period' => CarbonImmutable::parse($this->string('period')->toString().'-01'),
            'previous' => $string('previous'),
            'current' => $string('current'),
            'amount' => $this->string('amount')->toString(),
            'supply_number' => $string('supply_number'),
        ];
    }
}
