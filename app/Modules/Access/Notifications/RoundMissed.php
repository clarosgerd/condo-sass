<?php

declare(strict_types=1);

namespace App\Modules\Access\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * RD1 (ACC-17): "No se hizo la ronda". A la administración, por la cola; los datos llegan armados
 * porque en la cola no hay condominio activo.
 */
final class RoundMissed extends UserNotification implements HasPush, ShouldQueue
{
    public function __construct(
        public readonly string $condominium,
        public readonly string $round,
        public readonly string $when,
        public readonly string $url,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::Rounds;
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':condominium: no se hizo la ronda «:round»', ['condominium' => $this->condominium, 'round' => $this->round]))
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]))
            ->line(__('Nadie pasó por los puntos de la ronda «:round» de :when.', ['round' => $this->round, 'when' => $this->when]))
            ->action(__('Ver las rondas'), $this->url)
            ->line(__('Estos avisos se apagan en Mi cuenta → Notificaciones.'));
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: __(':condominium: ronda no hecha', ['condominium' => $this->condominium]),
            body: __('«:round», :when', ['round' => $this->round, 'when' => $this->when]),
            link: 'app://guard/rounds',
            url: $this->url,
        );
    }
}
