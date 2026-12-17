<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * H2: recordatorio de deuda. Le avisa al responsable de pago de una unidad qué cargos vencieron y
 * qué multa generaron, y cuánto debe hoy.
 */
final class LateFeeReminder extends Notification
{
    use Queueable;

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

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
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
}
