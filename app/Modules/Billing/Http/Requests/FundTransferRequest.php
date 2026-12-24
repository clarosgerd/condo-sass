<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * FO1 (FON-04): apartar plata del saldo libre a un fondo o devolverla. Que el fondo alcance, el mes
 * abierto y la fecha no futura los controla RegisterFundTransfer.
 */
final class FundTransferRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => str_replace(',', '.', trim((string) $this->input('amount'))),
            'reason' => trim((string) $this->input('reason')),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'fund_id' => ['required', 'integer'],
            'direction' => ['required', 'in:in,out'],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'transferred_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['fund_id' => __('fondo'), 'direction' => __('movimiento'), 'amount' => __('monto'), 'transferred_on' => __('fecha'), 'reason' => __('motivo')];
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
     * @return array{fund_id: int, direction: 'in'|'out', amount: int, transferred_on: CarbonImmutable, reason: string}
     */
    public function transferData(): array
    {
        return [
            'fund_id' => $this->integer('fund_id'),
            'direction' => $this->string('direction')->toString() === 'out' ? 'out' : 'in',
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'transferred_on' => CarbonImmutable::createFromFormat('!Y-m-d', $this->string('transferred_on')->toString()) ?: CarbonImmutable::now()->startOfDay(),
            'reason' => $this->string('reason')->toString(),
        ];
    }
}
