<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\Push\HasPush;
use App\Notifications\Push\PushMessage;
use App\Notifications\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * J2: cargos nuevos para las unidades de una persona, agrupados en un solo aviso por generación
 * (04-api-movil §8.1: agrupar avisos del mismo tipo). Va por la cola: una generación llega a todo el
 * condominio. Los datos llegan armados: en la cola no hay condominio activo.
 */
final class ChargesCreated extends UserNotification implements HasPush, ShouldQueue
{
    /**
     * @param  list<array{unit: string, concept: string, amount: string, due_date: string}>  $charges
     */
    public function __construct(
        public readonly string $condominium,
        public readonly array $charges,
        public readonly string $total,
        public readonly string $url,
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::Charges;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->charges);
        $message = (new MailMessage)
            ->subject(trans_choice(':condominium: tenés un cargo nuevo|:condominium: tenés :count cargos nuevos', $count, ['condominium' => $this->condominium, 'count' => $count]))
            ->greeting(__('¡Hola!'))
            ->line(trans_choice('La administración de :condominium generó este cargo:|La administración de :condominium generó estos cargos:', $count, ['condominium' => $this->condominium]));

        foreach ($this->charges as $charge) {
            $message->line(__('- :unit · :concept: :amount (vence el :date)', ['unit' => $charge['unit'], 'concept' => $charge['concept'], 'amount' => $charge['amount'], 'date' => $charge['due_date']]));
        }

        return $message
            ->line(__('Total: :total.', ['total' => $this->total]))
            ->action(__('Ver mis pagos'), $this->url);
    }

    public function toPush(User $notifiable): PushMessage
    {
        $count = count($this->charges);

        return new PushMessage(
            title: trans_choice(':condominium: un cargo nuevo|:condominium: :count cargos nuevos', $count, ['condominium' => $this->condominium, 'count' => $count]),
            body: $count === 1
                ? __(':concept: :amount, vence el :date.', ['concept' => $this->charges[0]['concept'], 'amount' => $this->charges[0]['amount'], 'date' => $this->charges[0]['due_date']])
                : __('Total: :total.', ['total' => $this->total]),
            link: 'app://charges',
            url: $this->url,
        );
    }
}
