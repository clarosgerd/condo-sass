<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Resources;

use App\Modules\Reservations\Http\Controllers\SignedPhotoController;
use App\Modules\Reservations\Models\Amenity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * RS5: un área común con sus reglas, para el residente. Horas en la hora del condominio (HH:MM); sin
 * horario es todo el día. `days` va de 1 (lunes) a 7 (domingo).
 *
 * @mixin Amenity
 */
final class AmenityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            /** URL firmada que vence a los 10 minutos; null si no tiene foto. */
            'photo_url' => SignedPhotoController::url($this->resource),
            'schedule' => $this->scheduleLabel(),
            'days' => $this->days,
            'opens_at' => $this->opensAt(),
            'closes_at' => $this->closesAt(),
            'min_minutes' => $this->min_minutes,
            'max_minutes' => $this->max_minutes,
            'min_notice_hours' => $this->min_notice_hours,
            'max_advance_days' => $this->max_advance_days,
            'monthly_limit' => $this->monthly_limit,
            'requires_approval' => $this->requires_approval,
            /** Precio de uso, en centavos. 0 es gratis. */
            'price' => $this->price,
            /** La parte del precio que se paga para reservar, en centavos. */
            'booking_amount' => $this->booking_amount,
            /** Garantía, en centavos: se devuelve después del uso si no hubo daños. */
            'deposit' => $this->deposit,
            /** Cuántos días antes del uso vencen el saldo y la garantía. */
            'balance_due_days' => $this->balance_due_days,
            /** Cancelando con al menos estos días de anticipación, se devuelve la reserva. */
            'refund_notice_days' => $this->refund_notice_days,
        ];
    }
}
