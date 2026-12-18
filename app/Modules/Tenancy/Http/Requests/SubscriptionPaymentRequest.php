<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * J4: registrar un pago de una administradora. La fecha no puede ser futura.
 */
final class SubscriptionPaymentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['amount' => str_replace(',', '.', trim((string) $this->input('amount')))]);
    }

    /**
     * @return array<string, list<string|ValidationRule|Enum>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.SubscriptionAccount::today()->toDateString()],
            'method' => ['required', Rule::enum(SubscriptionPaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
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
            'paid_on.before_or_equal' => __('La fecha del pago no puede ser futura.'),
        ];
    }

    /**
     * @return array{amount: int, paid_on: CarbonImmutable, method: SubscriptionPaymentMethod, reference: string|null, notes: string|null}
     */
    public function paymentData(): array
    {
        $reference = $this->string('reference')->trim()->toString();
        $notes = $this->string('notes')->trim()->toString();

        return [
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'paid_on' => CarbonImmutable::createFromFormat('Y-m-d', $this->string('paid_on')->toString())->startOfDay(),
            'method' => SubscriptionPaymentMethod::from($this->string('method')->toString()),
            'reference' => $reference === '' ? null : $reference,
            'notes' => $notes === '' ? null : $notes,
        ];
    }
}
