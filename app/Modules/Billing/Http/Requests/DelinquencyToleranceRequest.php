<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\BillingSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * H1: la tolerancia de mora, en meses vencidos.
 */
final class DelinquencyToleranceRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return ['delinquency_tolerance_months' => ['required', 'integer', 'between:0,'.BillingSettings::MAX_TOLERANCE_MONTHS]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['delinquency_tolerance_months' => __('tolerancia')];
    }
}
