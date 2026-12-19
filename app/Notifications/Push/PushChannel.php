<?php

declare(strict_types=1);

namespace App\Notifications\Push;

use App\Jobs\SendPush;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * J2: canal de Notifications para push. No llama a FCM acá: encola SendPush (04-api-movil §8.1:
 * todo envío va en cola, con reintentos), que lo manda a cada dispositivo de la persona.
 */
final class PushChannel
{
    public function __construct(private readonly PushSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! $notification instanceof HasPush || ! $this->sender->enabled()) {
            return;
        }

        if (! $notifiable->deviceTokens()->exists()) {
            return;
        }

        dispatch(new SendPush($notifiable->id, $notification->toPush($notifiable)->toArray()));
    }
}
