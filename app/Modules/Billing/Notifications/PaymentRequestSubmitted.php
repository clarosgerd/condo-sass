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
 * J2 (02-arquitectura: PaymentRequestSubmitted → notificar a la administración): un residente avisó
 * un pago. A quienes cobran (billing.manage), para revisarlo.
 */
final class PaymentRequestSubmitted extends UserNotification implements HasPush
{
    public function __construct(
        public readonly string $condominium,
        public readonly string $unit,
        public readonly string $amount,
        public readonly string $submitter,
        public readonly string $url,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::PaymentRequests;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':condominium: pago avisado por :unit', ['condominium' => $this->condominium, 'unit' => $this->unit]))
            ->greeting(__('¡Hola!'))
            ->line(__(':name avisó un pago de :amount para :unit, con su comprobante.', ['name' => $this->submitter, 'amount' => $this->amount, 'unit' => $this->unit]))
            ->line(__('Revisalo para aprobarlo o rechazarlo.'))
            ->action(__('Revisar la solicitud'), $this->url);
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: __(':condominium: pago avisado por :unit', ['condominium' => $this->condominium, 'unit' => $this->unit]),
            body: __(':name avisó :amount. Revisalo.', ['name' => $this->submitter, 'amount' => $this->amount]),
            url: $this->url,
        );
    }
}
