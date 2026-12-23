<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Shared\Money\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PR1 (PRE-01): el presupuesto de un año, por cuenta: `lines[i][account_id]` y
 * `lines[i][amounts][0..11]` (enero primero; vacío es cero). Que las cuentas sirvan lo controla
 * SaveBudget.
 */
final class BudgetRequest extends FormRequest
{
    public const int MAX_LINES = 200;

    protected function prepareForValidation(): void
    {
        $lines = is_array($this->input('lines')) ? $this->input('lines') : [];

        $this->merge(['lines' => array_values(array_map(fn (mixed $line): array => [
            'account_id' => is_array($line) ? ($line['account_id'] ?? null) : null,
            'amounts' => array_map(
                fn (mixed $amount): string => str_replace(',', '.', trim(is_scalar($amount) ? (string) $amount : '')),
                is_array($line) && is_array($line['amounts'] ?? null) ? array_values($line['amounts']) : [],
            ),
        ], $lines))]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['present', 'array', 'max:'.self::MAX_LINES],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.amounts' => ['required', 'array', 'size:12'],
            'lines.*.amounts.*' => ['nullable', 'regex:'.Money::INPUT_PATTERN],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.*.amounts.*.regex' => __('Un monto como 1500 o 1500.50.'),
            'lines.*.amounts.size' => __('Cada cuenta lleva los doce meses.'),
        ];
    }

    /**
     * Sin las cuentas que quedaron en cero.
     *
     * @return list<array{account_id: int, amounts: list<int>}>
     */
    public function lines(): array
    {
        $lines = [];

        foreach ((array) $this->validated('lines') as $line) {
            $amounts = array_map(fn (mixed $amount): int => is_string($amount) && $amount !== '' ? Money::toMinor($amount) : 0, array_values((array) $line['amounts']));

            if (array_sum($amounts) > 0) {
                $lines[] = ['account_id' => (int) $line['account_id'], 'amounts' => $amounts];
            }
        }

        return $lines;
    }

    public function notes(): ?string
    {
        return is_string($this->input('notes')) ? $this->input('notes') : null;
    }
}
