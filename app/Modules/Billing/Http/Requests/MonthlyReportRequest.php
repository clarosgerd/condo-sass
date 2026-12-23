<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Shared\Money\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** RE4: las notas de la rendición y, en la primera, el saldo inicial (puede ser negativo). */
final class MonthlyReportRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $opening = trim((string) $this->input('opening_balance'));

        $this->merge([
            'notes' => trim((string) $this->input('notes')) ?: null,
            'opening_balance' => $opening === '' ? null : str_replace(',', '.', $opening),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:5000'],
            'opening_balance' => ['nullable', 'regex:/^-?\d{1,9}(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['notes' => __('notas'), 'opening_balance' => __('saldo inicial')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['opening_balance.regex' => __('Un monto como 15000 o 15000.50 (con un menos adelante si es negativo).')];
    }

    /**
     * @return array{notes: string|null, opening_balance: int|null}
     */
    public function reportData(): array
    {
        $opening = $this->input('opening_balance');

        return [
            'notes' => $this->filled('notes') ? $this->string('notes')->toString() : null,
            'opening_balance' => is_string($opening) ? (str_starts_with($opening, '-') ? -Money::toMinor(substr($opening, 1)) : Money::toMinor($opening)) : null,
        ];
    }
}
