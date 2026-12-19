<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushChannel;
use App\Notifications\Push\PushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * J2 (PLT-01): un aviso a una persona que respeta sus preferencias. Sale por correo si lo tiene
 * prendido y, si además implementa HasPush, por push cuando hay FCM y lo tiene prendido. A quien no es
 * un usuario (una dirección suelta) le llega por correo.
 */
abstract class UserNotification extends Notification
{
    use Queueable;

    abstract public function type(): NotificationType;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return ['mail'];
        }

        $channels = [];

        if (Preferences::wants($notifiable, $this->type(), 'mail')) {
            $channels[] = 'mail';
        }

        if ($this instanceof HasPush && app(PushSender::class)->enabled() && Preferences::wants($notifiable, $this->type(), 'push')) {
            $channels[] = PushChannel::class;
        }

        return $channels;
    }
}
