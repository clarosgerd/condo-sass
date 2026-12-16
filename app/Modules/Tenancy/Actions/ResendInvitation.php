<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\UserInvitation;
use App\Modules\Tenancy\Support\InvitationMailer;
use Illuminate\Validation\ValidationException;

/**
 * C7: reenvía una invitación no aceptada con un enlace nuevo (el anterior deja de servir) y otros
 * siete días de plazo. Devuelve el enlace nuevo.
 */
final class ResendInvitation
{
    public function __construct(private readonly InvitationMailer $mailer) {}

    public function handle(UserInvitation $invitation): string
    {
        if ($invitation->isAccepted()) {
            throw ValidationException::withMessages(['invitation' => __('Esa invitación ya fue aceptada.')]);
        }

        $token = UserInvitation::newToken();

        $invitation->forceFill([
            'token_hash' => UserInvitation::hashToken($token),
            'expires_at' => now()->addDays(UserInvitation::EXPIRES_IN_DAYS),
        ])->save();

        return $this->mailer->send($invitation, $token);
    }
}
