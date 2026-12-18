<?php

declare(strict_types=1);

namespace App\Modules\Exports\Notifications;

use App\Models\User;
use App\Modules\Exports\Models\Export;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * J1: la exportación grande que pidió ya se puede bajar (desde Exportaciones, con su sesión: el
 * correo no lleva el archivo ni un enlace que lo baje sin entrar).
 */
final class ExportReady extends Notification
{
    use Queueable;

    public function __construct(public readonly Export $export, public readonly string $condominium) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':condominium: tu exportación de :title está lista', ['condominium' => $this->condominium, 'title' => $this->export->title]))
            ->greeting(__('Hola, :name', ['name' => $notifiable->name]))
            ->line(__('Ya está lista la exportación de :title (:format, :rows).', [
                'title' => $this->export->title,
                'format' => $this->export->format->label(),
                'rows' => trans_choice(':count fila|:count filas', (int) $this->export->rows, ['count' => (int) $this->export->rows]),
            ]))
            ->line(__('La podés bajar durante :days días.', ['days' => Export::KEEP_DAYS]))
            ->action(__('Ver mis exportaciones'), route('condominium.exports.index'));
    }
}
