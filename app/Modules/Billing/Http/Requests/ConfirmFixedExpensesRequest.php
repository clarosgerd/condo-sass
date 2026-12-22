<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * EG2 (EGR-04): la carga de los gastos fijos de un mes. Llegan solo los elegidos, cada uno con el
 * monto y la fecha revisados. El mes no puede ser futuro, ni las fechas (en la hora del condominio).
 */
final class ConfirmFixedExpensesRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        $this->merge(['items' => array_values(array_map(fn (mixed $item): mixed => is_array($item)
            ? [...$item, 'amount' => str_replace(',', '.', trim((string) ($item['amount'] ?? '')))]
            : $item, is_array($items) ? $items : []))]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        $today = $this->today()->toDateString();

        return [
            'period' => ['required', 'date_format:Y-m', 'before_or_equal:'.substr($today, 0, 7)],
            'items' => ['array'],
            'items.*.template_id' => ['required', 'integer', 'distinct'],
            'items.*.amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'items.*.spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period.before_or_equal' => __('No se cargan gastos de un mes que todavía no empezó.'),
            'items.*.amount.required' => __('Falta el monto.'),
            'items.*.amount.regex' => __('Un monto como 150 o 150.50.'),
            'items.*.amount.not_regex' => __('El monto tiene que ser mayor que cero.'),
            'items.*.spent_on.required' => __('Falta la fecha.'),
            'items.*.spent_on.before_or_equal' => __('La fecha no puede ser futura.'),
        ];
    }

    public function month(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $this->string('period')->toString()) ?: $this->today()->startOfMonth();
    }

    /**
     * @return list<array{template_id: int, amount: int, spent_on: CarbonImmutable}>
     */
    public function items(): array
    {
        $items = [];

        // Ya validados: id entero, monto con el formato de Money y fecha Y-m-d.
        foreach ($this->collect('items') as $item) {
            $items[] = [
                'template_id' => (int) data_get($item, 'template_id'),
                'amount' => Money::toMinor((string) data_get($item, 'amount')),
                'spent_on' => CarbonImmutable::createFromFormat('!Y-m-d', (string) data_get($item, 'spent_on')) ?: $this->today(),
            ];
        }

        return $items;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->startOfDay();
    }
}
