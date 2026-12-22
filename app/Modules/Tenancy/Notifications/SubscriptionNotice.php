<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * X2: un correo sobre el plan de una administradora. Es de la cuenta con la plataforma, no de un
 * condominio: no se apaga en las preferencias.
 */
final class SubscriptionNotice extends Notification
{
    use Queueable;

    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public readonly string $subject,
        public readonly array $lines,
        public readonly string $action,
        public readonly string $url,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->greeting(__('¡Hola!'))
            ->lines($this->lines)
            ->action($this->action, $this->url);
    }
}
