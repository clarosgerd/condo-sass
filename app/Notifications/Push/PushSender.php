<?php

declare(strict_types=1);

namespace App\Notifications\Push;

/**
 * J2 (02-arquitectura: los límites externos son adaptadores): quien entrega los push. FCM cuando hay
 * credenciales; si no, NullPushSender y los avisos salen solo por correo.
 */
interface PushSender
{
    public function enabled(): bool;

    public function send(string $token, PushMessage $message): PushResult;
}
