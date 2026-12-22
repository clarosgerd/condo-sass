<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Support;

use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\AmenityBlock;
use App\Modules\Reservations\Models\Reservation;
use Carbon\CarbonImmutable;

/**
 * RS2 (RES-06): qué reglas del área no cumple una reserva. Vale para la administración y, en RS4, para
 * los residentes. A la administración no se le aplican la anticipación ni el límite por vivienda; el
 * resto sí (área activa, días, horario, duración, bloqueos y solapes).
 *
 * Las horas se miran en la zona del condominio. Una reserva no cruza la medianoche: puede terminar justo
 * a las 00:00 del día siguiente.
 */
final class ReservationRules
{
    public const string TAKEN = 'Ese horario ya no está disponible.';

    /**
     * @return array<string, string> campo => mensaje; vacío si cumple todo.
     */
    public static function violations(
        Amenity $amenity,
        CarbonImmutable $start,
        CarbonImmutable $end,
        int $unitId,
        string $timezone,
        bool $byAdministration,
        ?int $ignore = null,
    ): array {
        $now = CarbonImmutable::now();
        $localStart = $start->setTimezone($timezone);
        $localEnd = $end->setTimezone($timezone);

        if (! $amenity->is_active) {
            return ['amenity_id' => __('Esa área no se está ofreciendo para reservar.')];
        }

        if ($end->lessThanOrEqualTo($start)) {
            return ['ends_at' => __('La reserva tiene que terminar después de empezar.')];
        }

        if (! $localEnd->isSameDay($localStart) && ! $localEnd->equalTo($localStart->startOfDay()->addDay())) {
            return ['ends_at' => __('La reserva tiene que terminar el mismo día.')];
        }

        if ($start->lessThan($now)) {
            return ['starts_at' => __('Ese horario ya pasó.')];
        }

        if (! in_array($localStart->isoWeekday(), $amenity->days, true)) {
            return ['starts_at' => __(':area no se reserva ese día.', ['area' => $amenity->name])];
        }

        if ($amenity->opensAt() !== null) {
            $opens = $localStart->setTimeFromTimeString((string) $amenity->opensAt());
            $closes = $localStart->setTimeFromTimeString((string) $amenity->closesAt());

            if ($localStart->lessThan($opens) || $localEnd->greaterThan($closes)) {
                return ['starts_at' => __(':area se puede usar de :start a :end.', ['area' => $amenity->name, 'start' => $amenity->opensAt(), 'end' => $amenity->closesAt()])];
            }
        }

        $minutes = (int) $start->diffInMinutes($end);

        if ($minutes < $amenity->min_minutes || $minutes > $amenity->max_minutes) {
            return ['ends_at' => __('La reserva tiene que durar entre :min y :max minutos.', ['min' => $amenity->min_minutes, 'max' => $amenity->max_minutes])];
        }

        if (! $byAdministration) {
            if ($start->lessThan($now->addHours($amenity->min_notice_hours))) {
                return ['starts_at' => __('Hay que pedirla con al menos :hours horas de anticipación.', ['hours' => $amenity->min_notice_hours])];
            }

            if ($localStart->greaterThan($now->setTimezone($timezone)->startOfDay()->addDays($amenity->max_advance_days + 1))) {
                return ['starts_at' => __('Se puede pedir hasta :days días antes.', ['days' => $amenity->max_advance_days])];
            }

            if ($amenity->monthly_limit !== null) {
                $month = $localStart->startOfMonth();
                $count = Reservation::query()->holding()
                    ->where('amenity_id', $amenity->id)->where('unit_id', $unitId)
                    ->where('starts_at', '>=', $month->utc())->where('starts_at', '<', $month->addMonth()->utc())
                    ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore))
                    ->count();

                if ($count >= $amenity->monthly_limit) {
                    return ['starts_at' => __('Tu vivienda ya tiene :count reservas de :area ese mes, el máximo.', ['count' => $count, 'area' => $amenity->name])];
                }
            }
        }

        $block = AmenityBlock::query()->where('amenity_id', $amenity->id)->overlapping($start, $end)->first();

        if ($block !== null) {
            return ['starts_at' => __(':area no está disponible en ese horario: :reason.', ['area' => $amenity->name, 'reason' => $block->reason])];
        }

        $taken = Reservation::query()->holding()->where('amenity_id', $amenity->id)->overlapping($start, $end)
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore))
            ->exists();

        return $taken ? ['starts_at' => __(self::TAKEN)] : [];
    }
}
