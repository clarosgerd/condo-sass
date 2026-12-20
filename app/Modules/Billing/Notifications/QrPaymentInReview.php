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
 * W2 (PAY-05): entró un pago por QR que no se pudo registrar solo. A quienes cobran (billing.manage).
 */
final class QrPaymentInReview extends UserNotification implements HasPush
{
    public function __construct(
        public readonly string $condominium,
        public readonly string $unit,
        public readonly string $amount,
        public readonly string $reason,
        public readonly string $url,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::PaymentRequests;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':condominium: un pago por QR espera tu revisión', ['condominium' => $this->condominium]))
            ->greeting(__('¡Hola!'))
            ->line(__('Entraron :amount de :unit y no se registraron solos.', ['amount' => $this->amount, 'unit' => $this->unit]))
            ->line(__('Motivo: :reason', ['reason' => $this->reason]))
            ->line(__('Decidí si se aplica a la unidad o se devuelve.'))
            ->action(__('Revisar el pago'), $this->url);
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: __(':condominium: un pago por QR espera tu revisión', ['condominium' => $this->condominium]),
            body: __(':unit pagó :amount. :reason.', ['unit' => $this->unit, 'amount' => $this->amount, 'reason' => $this->reason]),
            url: $this->url,
        );
    }
}
