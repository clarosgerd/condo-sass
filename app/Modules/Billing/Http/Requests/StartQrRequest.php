<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * W1: hasta qué cargo pagar. Sin monto: lo calcula el servidor.
 */
final class StartQrRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return ['last_charge_id' => ['required', 'integer']];
    }
}
