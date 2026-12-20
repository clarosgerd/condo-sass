<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W2 (PAY-05): anota qué se decidió con un pago en revisión del condominio activo o, con `platform`, de la plataforma. Con la fila
 * bloqueada: dos personas no lo resuelven dos veces. Lo marcado para devolver todavía se puede aplicar,
 * si no se devolvió.
 */
final class ResolveIntent
{
    /**
     * @param  array{note?: string|null, refunded_on?: CarbonImmutable, refund_reference?: string|null}  $data
     * @param  (Closure(PaymentIntent): mixed)|null  $within  lo que se hace en la misma transacción, como registrar el abono
     */
    public function handle(int $intentId, Resolution $to, int $userId, array $data = [], ?Closure $within = null, bool $platform = false): PaymentIntent
    {
        return DB::transaction(function () use ($intentId, $to, $userId, $data, $within, $platform): PaymentIntent {
            $intent = ($platform ? PaymentIntent::platform() : PaymentIntent::query())->lockForUpdate()->findOrFail($intentId);

            $valid = match ($to) {
                Resolution::Applied => $intent->needsReview() || $intent->resolution === Resolution::Refund,
                Resolution::Refund => $intent->needsReview(),
                Resolution::Refunded => $intent->resolution === Resolution::Refund,
            };

            if (! $valid) {
                throw ValidationException::withMessages(['intent' => __('Otra persona ya resolvió este pago.')]);
            }

            if ($within !== null) {
                $within($intent);
            }

            $intent->forceFill([
                'resolution' => $to,
                'resolved_by' => $userId,
                'resolved_at' => now(),
                // Al confirmar la devolución se conserva el motivo con que se marcó.
                'resolution_note' => $to === Resolution::Refunded ? $intent->resolution_note : ($data['note'] ?? null),
                'refunded_on' => ($data['refunded_on'] ?? null)?->toDateString(),
                'refund_reference' => $data['refund_reference'] ?? null,
            ])->save();

            return $intent;
        });
    }
}
