<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * G3: le avisa al residente que su solicitud de pago se aprobó (con el número de recibo) o se
 * rechazó (con el motivo).
 */
final class PaymentRequestReviewed extends UserNotification implements HasPush
{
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

    public function type(): NotificationType
    {
        return NotificationType::PaymentRequests;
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

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: $this->approved
                ? __(':condominium: pago aprobado', ['condominium' => $this->condominium])
                : __(':condominium: pago rechazado', ['condominium' => $this->condominium]),
            body: $this->approved
                ? __('Tu pago de :amount para :unit quedó registrado (recibo N.º :number).', ['amount' => $this->amount, 'unit' => $this->unit, 'number' => (string) $this->receiptNumber])
                : __('Tu pago de :amount para :unit: :reason', ['amount' => $this->amount, 'unit' => $this->unit, 'reason' => (string) $this->reason]),
            link: 'app://payments',
            url: $this->url,
            collapseKey: 'payment-request',
        );
    }
}
