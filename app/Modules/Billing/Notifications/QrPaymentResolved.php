<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Modules\Payments\Enums\Resolution;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * W2 (PAY-05): a quien pagó, en qué quedó su pago en revisión.
 */
final class QrPaymentResolved extends UserNotification implements HasPush
{
    /**
     * @param  string|null  $detail  el número de recibo, el motivo o la referencia de la devolución
     */
    public function __construct(
        public readonly string $condominium,
        public readonly string $unit,
        public readonly string $amount,
        public readonly Resolution $resolution,
        public readonly ?string $detail,
        public readonly string $url,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::PaymentRequests;
    }

    public function title(): string
    {
        return match ($this->resolution) {
            Resolution::Applied => __('se aplicó tu pago'),
            Resolution::Refund => __('te van a devolver un pago'),
            Resolution::Refunded => __('te devolvieron un pago'),
        };
    }

    public function body(): string
    {
        $values = ['amount' => $this->amount, 'unit' => $this->unit, 'detail' => (string) $this->detail];

        return match ($this->resolution) {
            Resolution::Applied => __('La administración revisó tu pago de :amount para :unit y lo registró con el recibo N.º :detail.', $values),
            Resolution::Refund => __('La administración te va a devolver :amount del pago para :unit. Motivo: :detail', $values),
            Resolution::Refunded => $this->detail === null
                ? __('La administración te devolvió :amount del pago para :unit.', $values)
                : __('La administración te devolvió :amount del pago para :unit. Referencia: :detail', $values),
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->condominium.': '.$this->title())
            ->greeting(__('¡Hola!'))
            ->line($this->body())
            ->action(__('Ver el pago'), $this->url);
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: $this->condominium.': '.$this->title(),
            body: $this->body(),
            link: 'app://payments',
            url: $this->url,
            collapseKey: 'qr-payment',
        );
    }
}
