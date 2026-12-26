<?php

declare(strict_types=1);

namespace App\Modules\Access\Notifications;

use App\Models\User;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushChannel;
use App\Notifications\Push\PushMessage;
use App\Notifications\Push\PushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * AL1 (ACC-18): los avisos de una alarma, y LF1 (ACC-19) el de un menor perdido. No se pueden apagar: salen siempre por correo y, si hay
 * FCM, por push con prioridad alta. Los datos llegan armados, porque en la cola no hay condominio
 * activo. Si la cola se atrasa, portería igual la ve en pantalla (se consulta cada 15 segundos).
 */
final class AlarmNotice extends Notification implements HasPush, ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public readonly string $condominium,
        public readonly string $title,
        public readonly array $lines,
        public readonly string $url,
        public readonly string $link,
        public readonly string $tag,
        public readonly ?string $action = null,
        public readonly ?string $footer = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User && app(PushSender::class)->enabled() ? ['mail', PushChannel::class] : ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__(':condominium: :title', ['condominium' => $this->condominium, 'title' => $this->title]))
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]));

        foreach ($this->lines as $line) {
            $message->line($line);
        }

        return $message->action($this->action ?? __('Ver la alarma'), $this->url)
            ->line($this->footer ?? __('Los avisos de alarma no se pueden apagar.'));
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: __(':condominium: :title', ['condominium' => $this->condominium, 'title' => $this->title]),
            body: implode(' · ', $this->lines),
            link: $this->link,
            collapseKey: $this->tag,
            url: $this->url,
            urgent: true,
        );
    }
}
