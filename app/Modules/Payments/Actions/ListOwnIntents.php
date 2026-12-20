<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\PaymentPurposes;
use Illuminate\Database\Eloquent\Builder;

/**
 * W1: los cobros de una persona que siguen abiertos: los QR sin pagar y los pagos en revisión.
 */
final class ListOwnIntents
{
    public function __construct(private readonly PaymentPurposes $purposes) {}

    /**
     * @return list<array{id: int, title: string, amount: int, status: string, status_label: string, expires_at: string}>
     */
    public function handle(int $userId, string $purpose): array
    {
        return array_values(PaymentIntent::query()
            ->where('created_by', $userId)
            ->where('purpose', $purpose)
            ->where(fn (Builder $query) => $query
                ->where('status', IntentStatus::Mismatch)
                ->orWhere(fn (Builder $query) => $query->where('status', IntentStatus::Pending)->where('expires_at', '>', now())))
            ->orderByDesc('id')
            ->get()
            ->map(fn (PaymentIntent $intent): array => [
                'id' => $intent->id,
                'title' => $this->purposes->describe($intent)['title'],
                'amount' => $intent->amount,
                'status' => $intent->status->value,
                'status_label' => $intent->status->label(),
                'expires_at' => $intent->expires_at->toIso8601String(),
            ])->all());
    }
}
