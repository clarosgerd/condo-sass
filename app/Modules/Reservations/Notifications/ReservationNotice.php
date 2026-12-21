<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * RS4 (RES-04, RES-05): un aviso de reservas. Los textos llegan armados por ReservationNotices, porque
 * en la cola no hay condominio activo. Sale después de que se guarda lo que avisa.
 */
final class ReservationNotice extends UserNotification implements HasPush, ShouldQueue
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public readonly string $condominium,
        public readonly string $title,
        public readonly array $lines,
        public readonly string $action,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    public function type(): NotificationType
    {
        return NotificationType::Reservations;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->subject())
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]));

        foreach ($this->lines as $line) {
            $message->line($line);
        }

        return $message->action($this->action, $this->url);
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(title: $this->subject(), body: mb_strimwidth(implode(' ', $this->lines), 0, 180, '…'), url: $this->url);
    }

    private function subject(): string
    {
        return $this->condominium.': '.$this->title;
    }
}
