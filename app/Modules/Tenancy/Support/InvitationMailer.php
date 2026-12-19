<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Models\UserInvitation;
use App\Modules\Tenancy\Notifications\CondominiumInvitation;
use Illuminate\Support\Facades\Notification;

/**
 * Arma el enlace de una invitación y lo manda por correo. Devuelve el enlace.
 *
 * @internal
 */
final class InvitationMailer
{
    public function send(UserInvitation $invitation, string $token): string
    {
        $url = route('invitations.show', ['invitationToken' => $token]);

        Notification::route('mail', $invitation->email)->notify(new CondominiumInvitation(
            condominium: $invitation->condominium->name,
            role: $invitation->role->label(),
            unit: $invitation->unit?->code,
            url: $url,
            expiresAt: $invitation->expires_at,
        ));

        return $url;
    }
}
