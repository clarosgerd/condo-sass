<?php

declare(strict_types=1);

namespace App\Modules\Community\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Modules\Community\Models\Poll;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * VT1 (COM-03): se abrió una votación en la que podés votar, o (recordatorio) cierra en menos de un
 * día y todavía no votaste. Va por la cola; el nombre del condominio y la fecha de cierre llegan
 * armados (en la cola no hay condominio activo).
 */
final class PollNotice extends UserNotification implements HasPush, ShouldQueue
{
    public function __construct(
        public readonly Poll $poll,
        public readonly string $condominium,
        public readonly string $closes,
        public readonly bool $reminder = false,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::Polls;
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->reminder
                ? __(':condominium: la votación «:title» cierra pronto', ['condominium' => $this->condominium, 'title' => $this->poll->title])
                : __(':condominium: nueva votación', ['condominium' => $this->condominium]))
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]))
            ->line($this->reminder
                ? __('Todavía no votaste en «:title». Cierra el :closes.', ['title' => $this->poll->title, 'closes' => $this->closes])
                : __('Se abrió la votación «:title». Podés votar hasta el :closes.', ['title' => $this->poll->title, 'closes' => $this->closes]))
            ->line(__('El voto es secreto: nadie ve qué votaste.'))
            ->action(__('Votar'), route('condominium.community.polls.show', $this->poll->id));
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: $this->reminder ? __(':condominium: cierra pronto', ['condominium' => $this->condominium]) : __(':condominium: nueva votación', ['condominium' => $this->condominium]),
            body: $this->poll->title,
            link: 'app://polls/'.$this->poll->id,
            url: route('condominium.community.polls.show', $this->poll->id),
        );
    }
}
