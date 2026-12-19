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
 * J2: la administración registró un abono de una unidad (04-api-movil §8: pago confirmado). Al
 * responsable de pago, con el número de recibo.
 */
final class PaymentRegistered extends UserNotification implements HasPush
{
    public function __construct(
        public readonly string $condominium,
        public readonly string $unit,
        public readonly string $amount,
        public readonly string $paidOn,
        public readonly string $receiptNumber,
        public readonly string $url,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::Payments;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':condominium: recibimos tu pago', ['condominium' => $this->condominium]))
            ->greeting(__('¡Hola!'))
            ->line(__('La administración registró un abono de :amount del :date para :unit.', ['amount' => $this->amount, 'date' => $this->paidOn, 'unit' => $this->unit]))
            ->line(__('Tu recibo es el N.º :number.', ['number' => $this->receiptNumber]))
            ->action(__('Ver mis pagos'), $this->url);
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: __(':condominium: recibimos tu pago', ['condominium' => $this->condominium]),
            body: __(':amount para :unit (recibo N.º :number).', ['amount' => $this->amount, 'unit' => $this->unit, 'number' => $this->receiptNumber]),
            link: 'app://payments',
            url: $this->url,
        );
    }
}
