<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * G3: le avisa al residente que su solicitud de pago se aprobó (con el número de recibo) o se
 * rechazó (con el motivo).
 */
final class PaymentRequestReviewed extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $condominium,
        public readonly string $unit,
        public readonly string $amount,
        public readonly string $paidOn,
        public readonly bool $approved,
        public readonly ?string $reason,
        public readonly ?string $receiptNumber,
        public readonly string $url,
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
        $what = __('tu pago de :amount del :date para :unit', ['amount' => $this->amount, 'date' => $this->paidOn, 'unit' => $this->unit]);

        $message = (new MailMessage)->greeting(__('¡Hola!'));

        if ($this->approved) {
            return $message
                ->subject(__(':condominium: pago aprobado', ['condominium' => $this->condominium]))
                ->line(__('La administración aprobó :what.', ['what' => $what]))
                ->line(__('Tu recibo es el N.º :number.', ['number' => (string) $this->receiptNumber]))
                ->action(__('Ver mis pagos'), $this->url);
        }

        return $message
            ->subject(__(':condominium: pago rechazado', ['condominium' => $this->condominium]))
            ->line(__('La administración rechazó :what.', ['what' => $what]))
            ->line(__('Motivo: :reason', ['reason' => (string) $this->reason]))
            ->line(__('Si ya pagaste, volvé a avisar con el comprobante correcto.'))
            ->action(__('Ver mis pagos'), $this->url);
    }
}
