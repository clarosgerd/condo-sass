<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Shared\Money\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * CO1 (CON-01): las columnas elegidas para el extracto subido y, si el archivo no los trae, el saldo
 * inicial y final del banco. Que las columnas sirvan lo controla ImportStatement.
 */
final class StatementImportRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['opening_balance', 'closing_balance'] as $key) {
            $this->merge([$key => str_replace(',', '.', trim((string) $this->input($key))) ?: null]);
        }
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'string', 'max:64'],
            'file_name' => ['nullable', 'string', 'max:255'],
            'mapping' => ['required', 'array'],
            'opening_balance' => ['nullable', 'regex:/^-?\d{1,9}(\.\d{1,2})?$/'],
            'closing_balance' => ['nullable', 'regex:/^-?\d{1,9}(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['opening_balance' => __('saldo inicial'), 'closing_balance' => __('saldo final')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $amount = __('Un monto como 1500 o 1500.50 (con un menos adelante si está en negativo).');

        return ['opening_balance.regex' => $amount, 'closing_balance.regex' => $amount];
    }

    /** @return array<string, mixed> */
    public function mapping(): array
    {
        /** @var array<string, mixed> $mapping */
        $mapping = (array) $this->input('mapping', []);

        return $mapping;
    }

    public function balance(string $key): ?int
    {
        $value = $this->input($key);

        if (! is_string($value)) {
            return null;
        }

        return str_starts_with($value, '-') ? -Money::toMinor(ltrim($value, '-')) : Money::toMinor($value);
    }
}
