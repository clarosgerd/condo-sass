<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Models\PaymentIntent;

/**
 * W1: deja sin efecto los QR que una persona generó antes para lo mismo, así no paga dos veces. Si uno
 * ya estaba pagado, se registra.
 */
final class CancelOwnIntents
{
    public function __construct(private readonly CloseIntent $close) {}

    /**
     * @param  array<string, mixed>  $subject  lo que tiene que coincidir de `subject`
     */
    public function handle(int $userId, string $purpose, array $subject, bool $platform = false): void
    {
        ($platform ? PaymentIntent::platform() : PaymentIntent::query())
            ->where('created_by', $userId)
            ->where('purpose', $purpose)
            ->whereJsonContains('subject', $subject)
            ->whereIn('status', [IntentStatus::Created, IntentStatus::Pending])
            ->pluck('id')
            ->each(fn (int $id) => $this->close->handle($id, IntentStatus::Cancelled));
    }
}
