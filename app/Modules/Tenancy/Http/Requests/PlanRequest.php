<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Support\UsageRate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Rules\Unique;

/**
 * D8: alta y edición de un plan.
 */
final class PlanRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|Unique|In>>
     */
    public function rules(): array
    {
        $plan = $this->route('plan');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('plans', 'name')->ignore($plan instanceof Plan ? $plan->id : null)],
            'max_units' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'min_units' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'monthly_price' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'unit_price' => ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'features' => ['array'],
            'features.*' => ['string', Rule::in(array_keys(Plan::FEATURES))],
            'is_active' => ['boolean'],
            // Vacío conserva el del plan (3 % en uno nuevo).
            'usage_rate' => ['nullable', 'regex:'.UsageRate::INPUT_PATTERN],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'max_units' => __('tope de viviendas'), 'min_units' => __('desde cuántas viviendas'), 'monthly_price' => __('suscripción mensual'),
            'unit_price' => __('precio por vivienda'), 'usage_rate' => __('porcentaje de lo recaudado'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'monthly_price.regex' => __('La suscripción tiene que ser un monto en bolivianos, con hasta dos decimales.'),
            'unit_price.regex' => __('El precio por vivienda tiene que ser un monto en bolivianos, con hasta dos decimales.'),
            'usage_rate.regex' => __('Un porcentaje de 1 a 3, como 3 o 2,5.'),
        ];
    }

    /**
     * @return array{name: string, max_units: int|null, min_units: int|null, monthly_price: string|null, unit_price: string|null, features: list<string>, is_active: bool, usage_rate: int|null}
     */
    public function planData(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'max_units' => $this->filled('max_units') ? $this->integer('max_units') : null,
            'min_units' => $this->filled('min_units') ? $this->integer('min_units') : null,
            'monthly_price' => $this->filled('monthly_price') ? $this->string('monthly_price')->toString() : null,
            'unit_price' => $this->filled('unit_price') ? $this->string('unit_price')->toString() : null,
            'features' => array_values(array_unique(array_map('strval', (array) $this->input('features', [])))),
            'is_active' => $this->boolean('is_active'),
            'usage_rate' => $this->filled('usage_rate') ? UsageRate::fromInput($this->string('usage_rate')->toString()) : null,
        ];
    }
}
