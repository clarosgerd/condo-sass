<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Support\UsageRate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * D8: alta y edición de un plan.
 */
final class PlanRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|Unique>>
     */
    public function rules(): array
    {
        $plan = $this->route('plan');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('plans', 'name')->ignore($plan instanceof Plan ? $plan->id : null)],
            'max_units' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'monthly_price' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'is_active' => ['boolean'],
            'usage_rate' => ['nullable', 'regex:'.UsageRate::INPUT_PATTERN],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['max_units' => __('tope de viviendas'), 'monthly_price' => __('precio mensual'), 'usage_rate' => __('porcentaje por uso')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'monthly_price.regex' => __('El precio mensual tiene que ser un monto en bolivianos, con hasta dos decimales.'),
            'usage_rate.regex' => __('Un porcentaje de 0 a 100, como 3 o 2,5.'),
        ];
    }

    /**
     * @return array{name: string, max_units: int|null, monthly_price: string|null, is_active: bool, usage_rate: int}
     */
    public function planData(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'max_units' => $this->filled('max_units') ? $this->integer('max_units') : null,
            'monthly_price' => $this->filled('monthly_price') ? $this->string('monthly_price')->toString() : null,
            'is_active' => $this->boolean('is_active'),
            'usage_rate' => $this->filled('usage_rate') ? UsageRate::fromInput($this->string('usage_rate')->toString()) : 0,
        ];
    }
}
