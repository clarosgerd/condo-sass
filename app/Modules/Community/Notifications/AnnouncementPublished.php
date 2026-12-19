<?php

declare(strict_types=1);

namespace App\Modules\Community\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Modules\Community\Models\Announcement;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * I2: aviso por correo de un comunicado nuevo. Va por la cola: a un condominio grande le llegan
 * cientos. Lleva el comienzo del texto y el enlace; leerlo en la app es lo que cuenta como lectura.
 * El nombre del condominio llega armado: en la cola no hay condominio activo.
 */
final class AnnouncementPublished extends UserNotification implements HasPush, ShouldQueue
{
    public const int EXCERPT = 400;

    public function __construct(public readonly Announcement $announcement, public readonly string $condominium) {}

    public function type(): NotificationType
    {
        return NotificationType::Announcements;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $condominium = $this->condominium;

        return (new MailMessage)
            ->subject(__(':condominium: :title', ['condominium' => $condominium, 'title' => $this->announcement->title]))
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]))
            ->line(__('La administración de :condominium publicó un comunicado:', ['condominium' => $condominium]))
            ->line('**'.$this->announcement->title.'**')
            ->line(Str::limit($this->announcement->body, self::EXCERPT))
            ->action(__('Leer el comunicado'), route('condominium.community.announcements.show', $this->announcement->id));
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: __(':condominium: comunicado', ['condominium' => $this->condominium]),
            body: $this->announcement->title,
            link: 'app://announcements/'.$this->announcement->id,
            url: route('condominium.community.announcements.show', $this->announcement->id),
        );
    }
}
