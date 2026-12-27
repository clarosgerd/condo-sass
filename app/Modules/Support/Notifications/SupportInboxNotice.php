<?php

declare(strict_types=1);

namespace App\Modules\Support\Notifications;

use App\Modules\Support\Models\SupportTicket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * SP1 (PLT-08): el correo al buzón de soporte (SUPPORT_EMAIL) por un pedido nuevo o una respuesta de la
 * administradora. Lleva el texto para leerlo sin entrar; se contesta desde el panel. Los datos llegan
 * armados: en la cola no hay condominio activo.
 */
final class SupportInboxNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public const string OPENED = 'opened';

    public const string REPLIED = 'replied';

    public function __construct(
        public readonly int $ticketId,
        public readonly string $organization,
        public readonly string $subject,
        public readonly string $kind,
        public readonly string $priority,
        public readonly string $author,
        public readonly string $body,
        public readonly int $attachments,
        public readonly string $event = self::OPENED,
    ) {}

    public static function for(SupportTicket $ticket, string $author, string $body, int $attachments, string $event): self
    {
        return new self(
            $ticket->id,
            $ticket->organization->name,
            $ticket->subject,
            $ticket->kind->label(),
            $ticket->priority->label(),
            $author,
            $body,
            $attachments,
            $event,
        );
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replace = ['number' => $this->ticketId, 'organization' => $this->organization, 'subject' => $this->subject];
        $mail = (new MailMessage)
            ->subject($this->event === self::REPLIED
                ? __('Soporte #:number: respondió :organization — :subject', $replace)
                : __('Soporte #:number: pedido nuevo de :organization — :subject', $replace))
            ->greeting($this->event === self::REPLIED ? __('Respuesta en un pedido') : __('Pedido nuevo'))
            ->line(__(':kind · prioridad :priority · de :author', ['kind' => $this->kind, 'priority' => $this->priority, 'author' => $this->author]))
            ->line(Str::limit($this->body, 1500));

        if ($this->attachments > 0) {
            $mail->line(trans_choice('{1} Trae 1 adjunto.|[2,*] Trae :count adjuntos.', $this->attachments, ['count' => $this->attachments]));
        }

        return $mail->action(__('Ver el pedido'), route('platform.support.show', $this->ticketId));
    }
}
