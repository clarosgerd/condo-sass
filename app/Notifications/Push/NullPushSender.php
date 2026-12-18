<?php

declare(strict_types=1);

namespace App\Notifications\Push;

/**
 * J2: sin credenciales de FCM no hay push (el criterio de J2: correo primero).
 */
final class NullPushSender implements PushSender
{
    public function enabled(): bool
    {
        return false;
    }

    public function send(string $token, PushMessage $message): PushResult
    {
        return PushResult::Failed;
    }
}
