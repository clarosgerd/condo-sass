<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * C7: correo con el enlace de la invitación. Se manda en el momento (sin cola) para que la
 * administración sepa enseguida si falló.
 */
final class CondominiumInvitation extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $condominium,
        public readonly string $role,
        public readonly ?string $unit,
        public readonly string $url,
        public readonly CarbonInterface $expiresAt,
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
        $as = $this->unit === null
            ? __('como :role', ['role' => mb_strtolower($this->role)])
            : __('como :role de :unit', ['role' => mb_strtolower($this->role), 'unit' => $this->unit]);

        return (new MailMessage)
            ->subject(__('Te invitaron a :condominium', ['condominium' => $this->condominium]))
            ->greeting(__('¡Hola!'))
            ->line(__('Te invitaron a :condominium :as.', ['condominium' => $this->condominium, 'as' => $as]))
            ->action(__('Aceptar la invitación'), $this->url)
            ->line(__('El enlace vence el :date. Si no esperabas esta invitación, ignorá este correo.', [
                'date' => $this->expiresAt->format('d/m/Y'),
            ]));
    }
}
