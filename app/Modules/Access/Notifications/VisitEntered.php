<?php

declare(strict_types=1);

namespace App\Modules\Access\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Q1 (ACC-12): "Entró tu visita". Va por la cola: portería no espera al servidor de correo. Los datos
 * llegan armados, porque en la cola no hay condominio activo, y nunca llevan el CI ni la placa.
 */
final class VisitEntered extends UserNotification implements HasPush, ShouldQueue
{
    public function __construct(
        public readonly string $condominium,
        public readonly ?string $name,
        public readonly ?string $unit,
        public readonly string $enteredAt,
        public readonly bool $group,
        public readonly bool $offSchedule,
        public readonly string $url,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::Visits;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__(':condominium: :what', ['condominium' => $this->condominium, 'what' => $this->what()]))
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]))
            ->line($this->unit === null
                ? __(':what. Ingreso: :at.', ['what' => $this->what(), 'at' => $this->enteredAt])
                : __(':what. Va a :unit. Ingreso: :at.', ['what' => $this->what(), 'unit' => $this->unit, 'at' => $this->enteredAt]));

        if ($this->group) {
            $message->line(__('Es la primera persona del grupo. No te avisamos de las demás: en la invitación ves cuántas entraron.'));
        }

        if ($this->offSchedule) {
            $message->line(__('Vino fuera de su día u horario.'));
        }

        return $message
            ->action(__('Ver mis visitas'), $this->url)
            ->line(__('Si no esperabas a nadie, avisá en portería. Estos avisos se apagan en Mi cuenta → Notificaciones.'));
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: __(':condominium: portería', ['condominium' => $this->condominium]),
            body: implode(' · ', array_filter([$this->what(), $this->unit, $this->offSchedule ? (string) __('fuera de horario') : null])),
            link: 'app://visits',
            url: $this->url,
        );
    }

    private function what(): string
    {
        return match (true) {
            $this->name === null => (string) __('Entró una visita'),
            $this->group => (string) __('Empezó a llegar :name', ['name' => $this->name]),
            default => (string) __('Entró :name', ['name' => $this->name]),
        };
    }
}
