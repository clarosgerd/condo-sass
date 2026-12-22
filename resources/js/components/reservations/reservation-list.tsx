import { CancelReservationDialog } from '@/components/reservations/cancel-reservation-dialog';
import { Badge } from '@/components/ui/badge';
import { formatLongDay } from '@/lib/format';
import type { Reservation } from '@/types';

/** RS2: reservas agrupadas por día, en el orden en que llegan. */
export function ReservationList({
    reservations,
    canCancel,
    empty,
}: {
    reservations: Reservation[];
    canCancel: boolean;
    empty: string;
}) {
    if (reservations.length === 0) {
        return (
            <p className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                {empty}
            </p>
        );
    }

    const days = reservations.reduce<Record<string, Reservation[]>>(
        (grouped, reservation) => ({
            ...grouped,
            [reservation.date]: [
                ...(grouped[reservation.date] ?? []),
                reservation,
            ],
        }),
        {},
    );

    return (
        <div className="space-y-5">
            {Object.entries(days).map(([day, items]) => (
                <section key={day} className="space-y-2">
                    <h2 className="text-sm font-medium first-letter:uppercase">
                        {formatLongDay(day)}
                    </h2>
                    <ul className="divide-y rounded-lg border text-sm">
                        {items.map((reservation) => (
                            <li
                                key={reservation.id}
                                data-reservation={reservation.id}
                                className="flex flex-wrap items-center justify-between gap-3 px-4 py-2"
                            >
                                <div className="min-w-0">
                                    <div className="font-medium">
                                        {reservation.start} a {reservation.end}{' '}
                                        · {reservation.amenity}
                                    </div>
                                    <div className="text-muted-foreground">
                                        {reservation.unit}
                                        {reservation.requester &&
                                            ` · pidió ${reservation.requester}`}
                                        {reservation.note &&
                                            ` · ${reservation.note}`}
                                    </div>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Badge
                                        variant={
                                            reservation.status === 'pending'
                                                ? 'outline'
                                                : 'secondary'
                                        }
                                    >
                                        {reservation.status_label}
                                    </Badge>
                                    {canCancel && (
                                        <CancelReservationDialog
                                            reservation={reservation}
                                        />
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}
