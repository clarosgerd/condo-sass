<?php

declare(strict_types=1);

namespace App\Modules\Staff\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * PE4 (PER-09): un aviso del personal (documentos por vencer, turnos sin cubrir). Los textos llegan
 * armados, porque en la cola no hay condominio activo.
 */
final class StaffNotice extends UserNotification implements HasPush, ShouldQueue
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public readonly string $subject,
        public readonly array $lines,
        public readonly string $action,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    public function type(): NotificationType
    {
        return NotificationType::Staff;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->subject)
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]));

        foreach ($this->lines as $line) {
            $message->line($line);
        }

        return $message->action($this->action, $this->url);
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(title: $this->subject, body: mb_strimwidth(implode(' ', $this->lines), 0, 180, '…'), url: $this->url);
    }
}
