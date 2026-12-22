<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** F3: anular un cargo pide el motivo, que queda en el cargo y en su contra-asiento. EG1: lo mismo para un egreso. */
final class VoidChargeRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => __('motivo')];
    }
}
