<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * D7: eliminar la cuenta pide la contraseña, como en la web: un celular desbloqueado no alcanza.
 */
final class DeleteAccountRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'current_password:sanctum']];
    }
}
