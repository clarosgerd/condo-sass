<?php

declare(strict_types=1);

namespace App\Modules\Community\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Modules\Community\Models\Meeting;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * MT1 (COM-04): te convocaron a una reunión, es mañana (recordatorio), ya está el acta o se canceló. Va por la
 * cola; el nombre del condominio y la fecha llegan armados (en la cola no hay condominio activo).
 * El link de la sala no va en el aviso: se entra con «Unirme», que registra la asistencia.
 */
final class MeetingNotice extends UserNotification implements HasPush, ShouldQueue
{
    public const string CALLED = 'called';

    public const string REMINDER = 'reminder';

    public const string MINUTES = 'minutes';

    public const string CANCELLED = 'cancelled';

    public function __construct(
        public readonly Meeting $meeting,
        public readonly string $condominium,
        public readonly string $when,
        public readonly string $kind = self::CALLED,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::Meetings;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $replace = ['condominium' => $this->condominium, 'title' => $this->meeting->title, 'when' => $this->when];
        $mail = (new MailMessage)
            ->subject(match ($this->kind) {
                self::REMINDER => __(':condominium: mañana es la reunión «:title»', $replace),
                self::MINUTES => __(':condominium: ya está el acta de «:title»', $replace),
                self::CANCELLED => __(':condominium: se canceló la reunión «:title»', $replace),
                default => __(':condominium: te convocan a «:title»', $replace),
            })
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]))
            ->line(match ($this->kind) {
                self::REMINDER => __('Te recordamos la reunión «:title», el :when.', $replace),
                self::MINUTES => __('El acta de la reunión «:title» del :when ya está en Documentos.', $replace),
                self::CANCELLED => __('Se canceló la reunión «:title» del :when.', $replace),
                default => __('Te convocan a la reunión «:title», el :when.', $replace),
            });

        if (in_array($this->kind, [self::CALLED, self::REMINDER], true) && $this->meeting->modality->hasLink()) {
            $mail->line(__('Para entrar, tocá «Unirme» en la reunión: así queda registrada tu asistencia.'));
        }

        return $mail->action(__('Ver la reunión'), route('condominium.community.meetings.show', $this->meeting->id));
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: match ($this->kind) {
                self::REMINDER => __(':condominium: reunión mañana', ['condominium' => $this->condominium]),
                self::MINUTES => __(':condominium: acta lista', ['condominium' => $this->condominium]),
                self::CANCELLED => __(':condominium: reunión cancelada', ['condominium' => $this->condominium]),
                default => __(':condominium: nueva reunión', ['condominium' => $this->condominium]),
            },
            body: $this->meeting->title.' · '.$this->when,
            link: 'app://meetings/'.$this->meeting->id,
            url: route('condominium.community.meetings.show', $this->meeting->id),
        );
    }
}
