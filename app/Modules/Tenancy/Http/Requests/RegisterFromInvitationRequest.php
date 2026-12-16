<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * C7: quien no tiene cuenta la crea desde la invitación. El correo es el de la invitación: no se
 * pide. Mismas reglas de contraseña que el registro.
 */
final class RegisterFromInvitationRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * @return array<string, array<int, Password|ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ];
    }
}
