<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * E3: tarifa de una cuenta desde un mes. Los montos llegan en la moneda del condominio con hasta
 * dos decimales; los ajustes vienen por id de vivienda y uno vacío se ignora (vale el calculado).
 * La autorización la hace la ruta (`can:`).
 */
final class AccountRateRequest extends FormRequest
{
    /** @var list<int>|null */
    private ?array $billableUnitIds = null;

    protected function prepareForValidation(): void
    {
        /** @var array<array-key, mixed> $overrides */
        $overrides = (array) $this->input('overrides', []);

        $this->merge([
            'overrides' => array_filter(
                array_map(fn (mixed $value) => is_string($value) ? str_replace(',', '.', trim($value)) : $value, $overrides),
                fn (mixed $value) => $value !== null && $value !== '',
            ),
            'amount' => is_string($amount = $this->input('amount')) ? str_replace(',', '.', trim($amount)) : $amount,
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        $types = array_column(ListBillableUnits::types(), 'value');

        return [
            'effective_from' => ['required', 'date_format:Y-m'],
            'method' => ['required', Rule::enum(RateMethod::class)],
            'amount' => [Rule::requiredIf(fn () => $this->input('method') !== RateMethod::ByType->value), 'nullable', 'regex:'.Money::INPUT_PATTERN],
            'amounts_by_type' => [Rule::requiredIf(fn () => $this->input('method') === RateMethod::ByType->value), 'nullable', 'array:'.implode(',', $types)],
            ...array_combine(
                array_map(fn (string $type) => "amounts_by_type.{$type}", $types),
                array_map(fn () => [Rule::requiredIf(fn () => $this->input('method') === RateMethod::ByType->value), 'nullable', 'regex:'.Money::INPUT_PATTERN], $types),
            ),
            'overrides' => ['array'],
            'overrides.*' => ['regex:'.Money::INPUT_PATTERN],
        ];
    }

    /**
     * Los ajustes tienen que ser de viviendas que cobran en el condominio activo.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var array<array-key, mixed> $overrides */
            $overrides = (array) $this->input('overrides', []);
            $unknown = array_diff(array_map('intval', array_keys($overrides)), $this->billableUnitIds());

            if ($unknown !== []) {
                $validator->errors()->add('overrides', __('Hay ajustes para unidades que no reciben cargos en este condominio.'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'effective_from' => __('vigente desde'),
            'method' => __('forma de cálculo'),
            'amount' => __('monto'),
            'amounts_by_type.dwelling' => __('monto por vivienda'),
            'amounts_by_type.commercial' => __('monto por local comercial'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $money = __('Tiene que ser un monto con hasta dos decimales.');

        return [
            'amount.regex' => $money,
            'amounts_by_type.*.regex' => $money,
            'overrides.*.regex' => $money,
            'effective_from.date_format' => __('Elegí el mes desde el que vale.'),
        ];
    }

    /**
     * @return array{effective_from: CarbonImmutable, method: RateMethod, amount: int|null, amounts_by_type: array<string, int>|null, overrides: array<int, int>}
     */
    public function rateData(): array
    {
        $method = RateMethod::from($this->string('method')->toString());
        /** @var array<string, string> $byType */
        $byType = (array) $this->input('amounts_by_type', []);
        /** @var array<int|string, string> $overrides */
        $overrides = (array) $this->input('overrides', []);
        $amount = $this->input('amount');

        $minorOverrides = [];

        foreach ($overrides as $unitId => $value) {
            $minorOverrides[(int) $unitId] = Money::toMinor($value);
        }

        return [
            'effective_from' => CarbonImmutable::parse($this->string('effective_from')->toString().'-01'),
            'method' => $method,
            'amount' => is_string($amount) && $amount !== '' ? Money::toMinor($amount) : null,
            'amounts_by_type' => $method === RateMethod::ByType ? array_map(fn (string $value) => Money::toMinor($value), $byType) : null,
            'overrides' => $minorOverrides,
        ];
    }

    /**
     * @return list<int>
     */
    private function billableUnitIds(): array
    {
        return $this->billableUnitIds ??= array_column(app(ListBillableUnits::class)->handle(), 'id');
    }
}
