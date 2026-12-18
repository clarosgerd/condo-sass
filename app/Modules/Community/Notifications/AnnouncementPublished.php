<?php

declare(strict_types=1);

namespace App\Modules\Community\Notifications;

use App\Models\User;
use App\Modules\Community\Models\Announcement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * I2: aviso por correo de un comunicado nuevo. Va por la cola: a un condominio grande le llegan
 * cientos. Lleva el comienzo del texto y el enlace; leerlo en la app es lo que cuenta como lectura.
 * El nombre del condominio llega armado: en la cola no hay condominio activo.
 */
final class AnnouncementPublished extends Notification implements ShouldQueue
{
    use Queueable;

    public const int EXCERPT = 400;

    public function __construct(public readonly Announcement $announcement, public readonly string $condominium) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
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
}
