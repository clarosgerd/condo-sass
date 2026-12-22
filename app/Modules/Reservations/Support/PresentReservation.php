<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Support;

use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\AmenityBlock;
use App\Modules\Reservations\Models\Reservation;

/**
 * RS2: cómo se mandan reservas y bloqueos al frente. Día y horas van ya en la hora del condominio, así
 * el navegador no convierte zonas.
 */
final class PresentReservation
{
    /**
     * RS1: un área con sus reglas. RS4: también para los residentes, que ven la foto y las reglas antes
     * de pedir.
     *
     * @return array<string, mixed>
     */
    public static function amenity(Amenity $amenity): array
    {
        return [
            'id' => $amenity->id,
            'name' => $amenity->name,
            'description' => $amenity->description,
            'photo_url' => $amenity->photo_path === null ? null : route('condominium.reservations.amenities.photo', [$amenity, 'v' => $amenity->updated_at?->getTimestamp()]),
            'is_active' => $amenity->is_active,
            'days' => $amenity->days,
            'opens_at' => $amenity->opensAt(),
            'closes_at' => $amenity->closesAt(),
            'min_minutes' => $amenity->min_minutes,
            'max_minutes' => $amenity->max_minutes,
            'min_notice_hours' => $amenity->min_notice_hours,
            'max_advance_days' => $amenity->max_advance_days,
            'monthly_limit' => $amenity->monthly_limit,
            'requires_approval' => $amenity->requires_approval,
            // RP1: montos en centavos.
            'price' => $amenity->price,
            'booking_amount' => $amenity->booking_amount,
            'deposit' => $amenity->deposit,
            'balance_due_days' => $amenity->balance_due_days,
            'refund_notice_days' => $amenity->refund_notice_days,
            'schedule' => $amenity->scheduleLabel(),
        ];
    }

    /**
     * @param  array<int, array{code: string}>  $units
     * @return array<string, mixed>
     */
    public static function reservation(Reservation $reservation, string $timezone, array $units): array
    {
        $start = $reservation->starts_at->toImmutable()->setTimezone($timezone);
        $end = $reservation->ends_at->toImmutable()->setTimezone($timezone);

        return [
            'id' => $reservation->id,
            'amenity_id' => $reservation->amenity_id,
            'amenity' => $reservation->amenity->name,
            'unit_id' => $reservation->unit_id,
            'unit' => $units[$reservation->unit_id]['code'] ?? '—',
            'date' => $start->toDateString(),
            'start' => $start->format('H:i'),
            'end' => $end->format('H:i'),
            'starts_at' => $reservation->starts_at->toIso8601String(),
            'ends_at' => $reservation->ends_at->toIso8601String(),
            'status' => $reservation->status->value,
            'status_label' => $reservation->status->label(),
            'note' => $reservation->note,
            'requester' => $reservation->requester?->name,
            'decision_note' => $reservation->decision_note,
            // RP1: montos en centavos, los de cuando se pidió.
            'price' => $reservation->price,
            'booking_amount' => $reservation->booking_amount,
            'deposit' => $reservation->deposit,
            'amount_to_confirm' => $reservation->amountToConfirm(),
            'payment_confirmed_at' => $reservation->payment_confirmed_at?->toIso8601String(),
            'no_charge' => $reservation->no_charge,
            // RP2: tiene cargos en la cuenta de la vivienda: se confirma sola al pagarse.
            'has_charges' => $reservation->booking_charge_id !== null,
            // RP3: al cancelar, lo que quedó a favor para devolver y lo que se quedó el condominio.
            'refunded_amount' => $reservation->refunded_amount,
            'kept_amount' => $reservation->kept_amount,
            // RP4: la garantía, después del uso: por cerrar, devuelta o retenida (con motivo).
            'deposit_to_close' => $reservation->depositToClose(),
            'deposit_outcome' => $reservation->deposit_outcome?->value,
            'deposit_outcome_label' => $reservation->deposit_outcome?->label(),
            'deposit_note' => $reservation->deposit_note,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function block(AmenityBlock $block, string $timezone): array
    {
        $start = $block->starts_at->toImmutable()->setTimezone($timezone);
        $end = $block->ends_at->toImmutable()->setTimezone($timezone);
        $allDay = $start->format('H:i') === '00:00' && $end->format('H:i') === '00:00';

        return [
            'id' => $block->id,
            'from' => $start->toDateString(),
            // Un bloqueo de días enteros termina a las 00:00 del día siguiente: se muestra el último día.
            'to' => ($allDay ? $end->subDay() : $end)->toDateString(),
            'start' => $allDay ? null : $start->format('H:i'),
            'end' => $allDay ? null : $end->format('H:i'),
            'reason' => $block->reason,
        ];
    }
}
