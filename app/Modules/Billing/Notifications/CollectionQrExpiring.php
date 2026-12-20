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
 * Bloque U: el QR de cobro del condominio está por vencer, o venció. A quienes cobran
 * (billing.manage), para que suban uno nuevo.
 */
final class CollectionQrExpiring extends UserNotification implements HasPush
{
    public function __construct(
        public readonly string $condominium,
        public readonly string $expiresOn,
        public readonly bool $expired,
        public readonly string $url,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::PaymentRequests;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting(__('¡Hola!'))
            ->line($this->body())
            ->line(__('Generá uno nuevo en tu banco y subilo. Mientras tanto, la cuenta bancaria sigue a la vista.'))
            ->action(__('Cambiar el QR'), $this->url);
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(title: $this->title(), body: $this->body(), url: $this->url);
    }

    private function title(): string
    {
        return $this->expired
            ? __(':condominium: venció el QR de cobro', ['condominium' => $this->condominium])
            : __(':condominium: el QR de cobro está por vencer', ['condominium' => $this->condominium]);
    }

    private function body(): string
    {
        return $this->expired
            ? __('El QR venció el :date y los residentes ya no lo ven.', ['date' => $this->expiresOn])
            : __('El QR vence el :date. Después, los residentes no lo van a ver.', ['date' => $this->expiresOn]);
    }
}
