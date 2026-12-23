<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Support;

use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Reports\ReportRange;

/**
 * @internal RE5 (REP-10): el uso de las áreas comunes en un rango (por el día en que empieza la
 * reserva), en el condominio activo. Cuenta solo las aprobadas:
 *
 * - Uso: reservas y horas.
 * - Ingresos: el precio de las que se cobran (sin las marcadas sin cargo).
 * - Garantías: lo que sigue en custodia (sin cerrar), lo devuelto y lo retenido. No es ingreso.
 */
final class ReservationReport
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @return array{
     *     amenities: list<array{id: int, name: string, reservations: int, minutes: int, revenue: int, deposits_held: int, deposits_returned: int, deposits_kept: int}>,
     *     totals: array{reservations: int, minutes: int, revenue: int, deposits_held: int, deposits_returned: int, deposits_kept: int},
     *     others: array{pending: int, awaiting_payment: int, rejected: int, cancelled: int}
     * }
     */
    public function build(ReportRange $range): array
    {
        [$start, $end] = $range->instants($this->condominium->handle()['timezone']);
        $reservations = Reservation::query()->where('starts_at', '>=', $start)->where('starts_at', '<', $end)->get();
        $approved = $reservations->where('status', ReservationStatus::Approved);
        $empty = ['reservations' => 0, 'minutes' => 0, 'revenue' => 0, 'deposits_held' => 0, 'deposits_returned' => 0, 'deposits_kept' => 0];
        $totals = $empty;
        $rows = [];

        foreach (Amenity::query()->orderBy('name')->orderBy('id')->get() as $amenity) {
            $row = ['id' => $amenity->id, 'name' => $amenity->name, ...$empty];

            foreach ($approved->where('amenity_id', $amenity->id) as $reservation) {
                $row['reservations']++;
                $row['minutes'] += (int) $reservation->starts_at->diffInMinutes($reservation->ends_at);
                $row['revenue'] += $reservation->no_charge ? 0 : $reservation->price;
                $row['deposits_held'] += $reservation->deposit > 0 && $reservation->deposit_outcome === null ? $reservation->deposit : 0;
                $row['deposits_returned'] += $reservation->refunded_amount;
                $row['deposits_kept'] += $reservation->kept_amount;
            }

            if ($row['reservations'] === 0 && ! $amenity->is_active) {
                continue;
            }

            foreach ($empty as $key => $zero) {
                $totals[$key] += $row[$key];
            }

            $rows[] = $row;
        }

        return [
            'amenities' => $rows,
            'totals' => $totals,
            'others' => [
                'pending' => $reservations->where('status', ReservationStatus::Pending)->count(),
                'awaiting_payment' => $reservations->where('status', ReservationStatus::AwaitingPayment)->count(),
                'rejected' => $reservations->where('status', ReservationStatus::Rejected)->count(),
                'cancelled' => $reservations->where('status', ReservationStatus::Cancelled)->count(),
            ],
        ];
    }
}
