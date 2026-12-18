<?php

declare(strict_types=1);

namespace App\Notifications\Push;

/**
 * J2: qué pasó al mandar un push a un dispositivo.
 */
enum PushResult
{
    case Sent;
    /** El token ya no sirve (UNREGISTERED): se borra. */
    case InvalidToken;
    /** Cuota o error pasajero (429, 5xx): se reintenta más tarde. */
    case Retry;
    /** Otro error: no se reintenta. */
    case Failed;
}
