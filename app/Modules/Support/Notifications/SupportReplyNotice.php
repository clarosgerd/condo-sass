<?php

declare(strict_types=1);

namespace App\Modules\Support\Notifications;

use App\Models\User;
use App\Modules\Support\Models\SupportTicket;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushChannel;
use App\Notifications\Push\PushMessage;
use App\Notifications\Push\PushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * SP1 (PLT-08): el soporte respondió el pedido o lo dio por resuelto. Es de la cuenta con la plataforma,
 * como los avisos del plan: no se apaga en las preferencias. Sale por correo y, si hay FCM, por push.
 */
final class SupportReplyNotice extends Notification implements HasPush, ShouldQueue
{
    use Queueable;

    public const string REPLIED = 'replied';

    public const string RESOLVED = 'resolved';

    public function __construct(
        public readonly int $ticketId,
        public readonly string $subject,
        public readonly string $body,
        public readonly string $event = self::REPLIED,
    ) {}

    public static function for(SupportTicket $ticket, string $body, string $event): self
    {
        return new self($ticket->id, $ticket->subject, $body, $event);
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return app(PushSender::class)->enabled() ? ['mail', PushChannel::class] : ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $replace = ['number' => $this->ticketId, 'subject' => $this->subject];
        $mail = (new MailMessage)
            ->subject($this->event === self::RESOLVED
                ? __('Soporte: resolvimos tu pedido #:number — :subject', $replace)
                : __('Soporte: te respondimos el pedido #:number — :subject', $replace))
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]));

        if ($this->event === self::RESOLVED) {
            $mail->line(__('Dimos por resuelto tu pedido «:subject». Si todavía te pasa, respondé en el mismo pedido y lo volvemos a abrir.', $replace));
        } else {
            $mail->line(__('Te respondimos en el pedido «:subject»:', $replace))->line(Str::limit($this->body, 1500));
        }

        return $mail->action(__('Ver el pedido'), route('support.show', $this->ticketId));
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: $this->event === self::RESOLVED ? __('Soporte: pedido resuelto') : __('Soporte: tenés una respuesta'),
            body: $this->event === self::RESOLVED ? $this->subject : Str::limit($this->body, 140),
            collapseKey: 'support-'.$this->ticketId,
            url: route('support.show', $this->ticketId),
        );
    }
}
