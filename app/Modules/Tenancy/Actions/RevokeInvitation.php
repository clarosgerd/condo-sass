<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\UserInvitation;
use Illuminate\Validation\ValidationException;

/**
 * C7: anula una invitación no aceptada: su enlace deja de servir. Una aceptada no se revoca: el
 * acceso se quita desde la vivienda o los roles.
 */
final class RevokeInvitation
{
    public function handle(UserInvitation $invitation): void
    {
        if ($invitation->isAccepted()) {
            throw ValidationException::withMessages(['invitation' => __('Esa invitación ya fue aceptada.')]);
        }

        $invitation->delete();
    }
}
