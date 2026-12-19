<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * N1 (ACC-09): en qué está una invitación. Se calcula (VisitInvitation::status), no se guarda.
 */
enum InvitationStatus: string
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Used = 'used';
    case Expired = 'expired';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => __('Programada'),
            self::Active => __('Vigente'),
            self::Used => __('Usada'),
            self::Expired => __('Vencida'),
            self::Revoked => __('Anulada'),
        };
    }

    /** Todavía sirve, hoy o más adelante: se puede compartir y anular. */
    public function isOpen(): bool
    {
        return $this === self::Scheduled || $this === self::Active;
    }
}
