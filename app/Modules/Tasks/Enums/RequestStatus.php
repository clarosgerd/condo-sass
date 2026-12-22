<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Enums;

/**
 * T1: en qué está una solicitud, dicho para quien la envió. No se guarda: sale de su tarea.
 */
enum RequestStatus: string
{
    case Sent = 'sent';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Sent => __('Enviada'),
            self::Accepted => __('Aceptada'),
            self::InProgress => __('En proceso'),
            self::Resolved => __('Resuelta'),
            self::Closed => __('Cerrada'),
        };
    }
}
