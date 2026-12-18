<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * J4: cobrarle un mes a una administradora. Sin vencimiento, vence el día 10 del mes siguiente.
 */
final class SubscriptionChargeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['amount' => str_replace(',', '.', trim((string) $this->input('amount')))]);
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'period' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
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

    /**
     * @return array{period: CarbonImmutable, amount: int, due_date: CarbonImmutable|null, notes: string|null}
     */
    public function chargeData(): array
    {
        $due = $this->string('due_date')->trim()->toString();
        $notes = $this->string('notes')->trim()->toString();

        return [
            'period' => CarbonImmutable::createFromFormat('Y-m-d', $this->string('period')->toString().'-01')->startOfDay(),
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'due_date' => $due === '' ? null : CarbonImmutable::createFromFormat('Y-m-d', $due)->startOfDay(),
            'notes' => $notes === '' ? null : $notes,
        ];
    }
}
