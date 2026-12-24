<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * FO1 (FON-01, FON-02): un fondo. Nombre único, fecha no futura ni de un mes cerrado, cuentas de
 * ingreso y desactivar en cero los controla SaveFund.
 */
final class FundRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'description' => trim((string) $this->input('description')) ?: null,
            'target' => str_replace(',', '.', trim((string) $this->input('target'))) ?: null,
            'opening_balance' => str_replace(',', '.', trim((string) $this->input('opening_balance'))) ?: '0',
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'target' => ['nullable', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'opening_balance' => ['required', 'regex:'.Money::INPUT_PATTERN],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'is_active' => ['sometimes', 'boolean'],
            'account_ids' => ['sometimes', 'array'],
            'account_ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('nombre'),
            'description' => __('descripción'),
            'target' => __('meta'),
            'opening_balance' => __('saldo inicial'),
            'starts_on' => __('fecha de arranque'),
            'account_ids' => __('cuentas'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target.regex' => __('Un monto como 20000 o 20000.50.'),
            'target.not_regex' => __('La meta tiene que ser mayor que cero, o dejala vacía.'),
            'opening_balance.regex' => __('Un monto como 1500 o 1500.50.'),
        ];
    }

    /**
     * @return array{name: string, description: string|null, target: int|null, opening_balance: int, starts_on: CarbonImmutable, is_active?: bool, account_ids: list<int>}
     */
    public function fundData(): array
    {
        $target = $this->input('target');
        $data = [
            'name' => $this->string('name')->toString(),
            'description' => $this->input('description') === null ? null : $this->string('description')->toString(),
            'target' => is_string($target) ? Money::toMinor($target) : null,
            'opening_balance' => Money::toMinor($this->string('opening_balance')->toString()),
            'starts_on' => CarbonImmutable::createFromFormat('!Y-m-d', $this->string('starts_on')->toString()) ?: CarbonImmutable::now()->startOfDay(),
            'account_ids' => array_values(array_map('intval', (array) $this->input('account_ids', []))),
        ];

        if ($this->has('is_active')) {
            $data['is_active'] = $this->boolean('is_active');
        }

        return $data;
    }
}
