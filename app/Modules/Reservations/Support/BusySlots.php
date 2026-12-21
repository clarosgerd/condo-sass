<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Support;

use App\Modules\Reservations\Actions\BuildReservationCalendar;
use App\Modules\Reservations\Models\Amenity;

/**
 * RS4 y RS5: lo ocupado de un área en un día (reservas pendientes y aprobadas, y bloqueos), en la hora
 * del condominio y sin vivienda, nota ni motivo: es lo que ve un residente.
 */
final class BusySlots
{
    /**
     * @return list<array{start: string, end: string, kind: string}>
     */
    public static function of(Amenity $amenity, string $date): array
    {
        $items = app(BuildReservationCalendar::class)->handle($amenity, 'day', $date)['items'];
        $slots = array_map(
            fn (array $item): array => ['start' => (string) $item['start'], 'end' => (string) $item['end'], 'kind' => (string) $item['kind']],
            array_filter($items, fn (array $item): bool => $item['date'] === $date),
        );
        usort($slots, fn (array $a, array $b): int => strcmp($a['start'], $b['start']));

        return $slots;
    }
}
