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
 * H2: recordatorio de deuda. Le avisa al responsable de pago de una unidad qué cargos vencieron y
 * qué multa generaron, y cuánto debe hoy.
 */
final class LateFeeReminder extends UserNotification implements HasPush
{
    /**
     * @param  list<array{concept: string, due_date: string, amount: string}>  $fees
     */
    public function __construct(
        public readonly string $condominium,
        public readonly string $unit,
        public readonly array $fees,
        public readonly string $debt,
        public readonly string $url,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::LateFees;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__(':condominium: tenés pagos vencidos en :unit', ['condominium' => $this->condominium, 'unit' => $this->unit]))
            ->greeting(__('¡Hola!'))
            ->line(__('Estos cargos de :unit vencieron sin pagarse y generaron una multa por mora:', ['unit' => $this->unit]));

        foreach ($this->fees as $fee) {
            $message->line(__('- :concept (venció el :date): multa de :amount', ['concept' => $fee['concept'], 'date' => $fee['due_date'], 'amount' => $fee['amount']]));
        }

        return $message
            ->line(__('Hoy la unidad debe :debt en total.', ['debt' => $this->debt]))
            ->line(__('Si ya pagaste, avisá el pago con el comprobante para que la administración lo registre.'))
            ->action(__('Ver mis pagos'), $this->url);
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            title: __(':condominium: pagos vencidos en :unit', ['condominium' => $this->condominium, 'unit' => $this->unit]),
            body: __('Hoy la unidad debe :debt en total.', ['debt' => $this->debt]),
            link: 'app://payments',
            url: $this->url,
            collapseKey: 'late-fees-'.$this->unit,
        );
    }
}
