<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\LateFeeType;
use App\Modules\Billing\Models\LateFeeRule;
use App\Shared\Money\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * H2: la regla de mora de una cuenta. El valor llega como en pantalla: "50" o "50,50" para un
 * monto fijo, "2,5" para un porcentaje. Que las cuentas sirvan lo controla SaveLateFeeRule.
 */
final class LateFeeRuleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['value' => str_replace(',', '.', trim((string) $this->input('value')))]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'fee_account_id' => ['required', 'integer'],
            'grace_days' => ['required', 'integer', 'between:0,'.LateFeeRule::MAX_GRACE_DAYS],
            'type' => ['required', Rule::enum(LateFeeType::class)],
            'value' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('type') === LateFeeType::Percent->value && is_numeric($this->input('value')) && (float) $this->input('value') > 100) {
                $validator->errors()->add('value', __('El porcentaje va de 0,01 a 100.'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'fee_account_id' => __('cuenta de multas'),
            'grace_days' => __('días de gracia'),
            'type' => __('tipo de multa'),
            'value' => __('valor'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'value.regex' => __('Un número como 50 o 2,5.'),
            'value.not_regex' => __('El valor tiene que ser mayor que cero.'),
        ];
    }

    /**
     * @return array{fee_account_id: int, grace_days: int, type: LateFeeType, value: int, is_active: bool}
     */
    public function ruleData(): array
    {
        // Fijo: centavos; porcentaje: centésimos de punto. Los dos con dos decimales: "2,5" → 250.
        return [
            'fee_account_id' => $this->integer('fee_account_id'),
            'grace_days' => $this->integer('grace_days'),
            'type' => LateFeeType::from($this->string('type')->toString()),
            'value' => Money::toMinor($this->string('value')->toString()),
            'is_active' => $this->boolean('is_active', true),
        ];
    }
}
