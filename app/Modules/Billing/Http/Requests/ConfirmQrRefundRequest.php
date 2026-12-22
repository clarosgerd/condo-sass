<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * W2: cuándo y cómo se devolvió un pago por QR.
 */
final class ConfirmQrRefundRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['reference' => trim((string) $this->input('reference')) ?: null]);
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'refunded_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['refunded_on' => __('fecha'), 'reference' => __('referencia')];
    }
}
