<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\PaymentMethod;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * G4: un reintegro desde un abono. Lo que depende del abono (que no supere su saldo a favor, que no
 * sea anterior) y la fecha futura los controla RegisterRefund.
 */
final class RefundRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => str_replace(',', '.', trim((string) $this->input('amount'))),
            'reason' => trim((string) $this->input('reason')),
            'reference' => trim((string) $this->input('reference')) ?: null,
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'treasury_id' => ['nullable', 'integer'],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'refunded_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'method' => __('forma de devolución'),
            'treasury_id' => __('caja'),
            'amount' => __('monto'),
            'refunded_on' => __('fecha'),
            'reason' => __('motivo'),
            'reference' => __('referencia'),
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
     * @return array{method: PaymentMethod, treasury_id: int|null, amount: int, refunded_on: CarbonImmutable, reason: string, reference: string|null}
     */
    public function refundData(): array
    {
        return [
            'method' => PaymentMethod::from($this->string('method')->toString()),
            'treasury_id' => $this->filled('treasury_id') ? $this->integer('treasury_id') : null,
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'refunded_on' => CarbonImmutable::createFromFormat('!Y-m-d', $this->string('refunded_on')->toString()) ?: CarbonImmutable::today(),
            'reason' => $this->string('reason')->toString(),
            'reference' => $this->input('reference'),
        ];
    }
}
