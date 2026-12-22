<?php

declare(strict_types=1);

namespace App\Modules\Payments\Support;

use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Models\PaymentIntent;

/**
 * W1: un cobro para quien lo generó, igual en la web y en la API. El QR va solo mientras sirve.
 */
final class IntentPresenter
{
    public function __construct(private readonly PaymentPurposes $purposes) {}

    /**
     * @return array{id: int, title: string, reference: string, status: string, status_label: string, review_label: string|null, resolution: string|null, resolution_note: string|null, refunded_on: string|null, refund_reference: string|null, amount: int, paid_amount: int|null, currency: string, qr_image: string|null, expires_at: string, paid_at: string|null, simulated: bool, platform: bool, payment_id: int|null, receipt_url: string|null, back_url: string}
     */
    public function present(PaymentIntent $intent): array
    {
        return [
            'id' => $intent->id,
            'reference' => $intent->reference,
            'status' => $intent->status->value,
            'status_label' => $intent->displayLabel(),
            'review_label' => $intent->review_reason?->label(),
            'resolution' => $intent->resolution?->value,
            'resolution_note' => $intent->resolution_note,
            'refunded_on' => $intent->refunded_on?->toDateString(),
            'refund_reference' => $intent->refund_reference,
            'amount' => $intent->amount,
            'paid_amount' => $intent->paid_amount,
            'currency' => $intent->currency,
            'qr_image' => $intent->status->isOpen() && $intent->expires_at->isFuture() ? $intent->qr_image : null,
            'expires_at' => $intent->expires_at->toIso8601String(),
            'paid_at' => $intent->paid_at?->toIso8601String(),
            'simulated' => $intent->account->provider === ProviderKey::Simulated,
            'platform' => $intent->is_platform,
            ...$this->purposes->describe($intent),
        ];
    }
}
