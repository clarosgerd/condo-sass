<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Resources;

use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\IntentPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * W1: un cobro por QR para la app. Montos en centavos. `qr_image` es una imagen en data URI, y null
 * cuando ya no sirve. Con `payment_id`, el recibo sale de `/payments/{id}/receipt`.
 *
 * @mixin PaymentIntent
 */
final class IntentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PaymentIntent $intent */
        $intent = $this->resource;
        $data = app(IntentPresenter::class)->present($intent);

        return [
            'id' => $data['id'],
            'title' => $data['title'],
            'status' => ['value' => $data['status'], 'label' => $data['status_label']],
            'review_reason' => $data['review_label'],
            /** Si fue a revisión, qué decidió la administración: applied, refund (por devolver), refunded o null. */
            'resolution' => $data['resolution'],
            'resolution_note' => $data['resolution_note'],
            'refunded_on' => $data['refunded_on'],
            'refund_reference' => $data['refund_reference'],
            'amount' => $data['amount'],
            'paid_amount' => $data['paid_amount'],
            'currency' => $data['currency'],
            'qr_image' => $data['qr_image'],
            'expires_at' => $data['expires_at'],
            'paid_at' => $data['paid_at'],
            'simulated' => $data['simulated'],
            'payment_id' => $data['payment_id'],
        ];
    }
}
