import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { ReservationList } from '@/components/reservations/reservation-list';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/condominium/reservations';
import type { Reservation } from '@/types';

export default function Reservations({
    reservations,
    can,
}: {
    reservations: Reservation[];
    can: { manage: boolean };
}) {
    return (
        <>
            <Head title="Reservas" />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Reservas"
                        description="Las próximas, pendientes y aprobadas. Una cancelada deja el horario libre."
                    />
                    {can.manage && (
                        <Button asChild>
                            <Link href={create()}>Nueva reserva</Link>
                        </Button>
                    )}
                </div>

                <ReservationList
                    reservations={reservations}
                    canCancel={can.manage}
                    empty="No hay reservas próximas."
                />
            </div>
        </>
    );
}

Reservations.layout = {
    breadcrumbs: [{ title: 'Reservas', href: index() }],
};
