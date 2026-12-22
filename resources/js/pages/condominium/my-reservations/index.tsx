import { Head, Link } from '@inertiajs/react';
import { ImageOff } from 'lucide-react';
import Heading from '@/components/heading';
import { CancelReservationDialog } from '@/components/reservations/cancel-reservation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatLongDay, formatMoney } from '@/lib/format';
import { costOf, rulesOf } from '@/lib/reservations';
import { index as myPayments } from '@/routes/condominium/billing/my-payments';
import { cancel, create, index } from '@/routes/condominium/my-reservations';
import type { Amenity, MyReservation } from '@/types';

const STATUS_VARIANT: Record<
    MyReservation['status'],
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    pending: 'outline',
    awaiting_payment: 'outline',
    approved: 'default',
    rejected: 'destructive',
    cancelled: 'secondary',
};

/** RS4 (RES-04): las reservas de mis viviendas y las áreas que puedo pedir. */
export default function MyReservations({
    amenities,
    upcoming,
    past,
}: {
    amenities: Amenity[];
    upcoming: MyReservation[];
    past: MyReservation[];
}) {
    return (
        <>
            <Head title="Mis reservas" />

            <div className="max-w-5xl space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Mis reservas"
                        description="Pedí un área común para tu vivienda. Si el área requiere aprobación, el horario queda tomado mientras la administración responde."
                    />
                    {amenities.length > 0 && (
                        <Button asChild>
                            <Link href={create()}>Pedir una reserva</Link>
                        </Button>
                    )}
                </div>

                <section className="space-y-3" aria-labelledby="upcoming">
                    <h2 id="upcoming" className="text-lg font-semibold">
                        Próximas
                    </h2>
                    {upcoming.length === 0 ? (
                        <p className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                            No tenés reservas próximas.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {upcoming.map((reservation) => (
                                <li
                                    key={reservation.id}
                                    data-my-reservation={reservation.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4"
                                >
                                    <div className="space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">
                                                {reservation.amenity}
                                            </span>
                                            <Badge
                                                variant={
                                                    STATUS_VARIANT[
                                                        reservation.status
                                                    ]
                                                }
                                            >
                                                {reservation.status ===
                                                'pending'
                                                    ? 'Espera aprobación'
                                                    : reservation.status_label}
                                            </Badge>
                                        </div>
                                        <div className="text-sm">
                                            {formatLongDay(reservation.date)},{' '}
                                            {reservation.start} a{' '}
                                            {reservation.end} ·{' '}
                                            {reservation.unit}
                                        </div>
                                        {reservation.status ===
                                            'awaiting_payment' && (
                                            <div
                                                data-to-pay
                                                className="text-sm font-medium"
                                            >
                                                Para confirmarla falta pagar{' '}
                                                {formatMoney(
                                                    reservation.amount_to_confirm,
                                                )}
                                                .{' '}
                                                {reservation.has_charges ? (
                                                    <>
                                                        Está en tu cuenta: se
                                                        confirma sola cuando la
                                                        pagás.{' '}
                                                        <Link
                                                            href={myPayments()}
                                                            className="underline"
                                                        >
                                                            Ir a Mis pagos
                                                        </Link>
                                                    </>
                                                ) : (
                                                    'La administración la confirma cuando recibe el pago.'
                                                )}
                                            </div>
                                        )}
                                        {reservation.note && (
                                            <div className="text-sm text-muted-foreground">
                                                {reservation.note}
                                            </div>
                                        )}
                                    </div>
                                    {reservation.can_cancel && (
                                        <CancelReservationDialog
                                            reservation={reservation}
                                            url={cancel(reservation.id).url}
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-3" aria-labelledby="amenities">
                    <h2 id="amenities" className="text-lg font-semibold">
                        Áreas comunes
                    </h2>
                    {amenities.length === 0 ? (
                        <p className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                            Todavía no hay áreas para reservar.
                        </p>
                    ) : (
                        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {amenities.map((amenity) => (
                                <li
                                    key={amenity.id}
                                    data-amenity={amenity.name}
                                    className="flex flex-col overflow-hidden rounded-lg border"
                                >
                                    {amenity.photo_url ? (
                                        <img
                                            src={amenity.photo_url}
                                            alt=""
                                            className="aspect-video w-full object-cover"
                                        />
                                    ) : (
                                        <div className="flex aspect-video w-full items-center justify-center bg-muted text-muted-foreground">
                                            <ImageOff
                                                className="size-8"
                                                aria-hidden
                                            />
                                        </div>
                                    )}
                                    <div className="flex flex-1 flex-col gap-2 p-4">
                                        <h3 className="font-medium">
                                            {amenity.name}
                                        </h3>
                                        {amenity.description && (
                                            <p className="text-sm text-muted-foreground">
                                                {amenity.description}
                                            </p>
                                        )}
                                        <p className="text-sm">
                                            {amenity.schedule}
                                        </p>
                                        <ul className="list-disc space-y-0.5 pl-5 text-sm text-muted-foreground">
                                            {[
                                                ...rulesOf(amenity),
                                                ...costOf(amenity),
                                            ].map((rule) => (
                                                <li key={rule}>{rule}</li>
                                            ))}
                                        </ul>
                                        <div className="mt-auto pt-2">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <Link
                                                    href={create({
                                                        query: {
                                                            area: amenity.id,
                                                        },
                                                    })}
                                                >
                                                    Reservar
                                                </Link>
                                            </Button>
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {past.length > 0 && (
                    <section className="space-y-3" aria-labelledby="past">
                        <h2 id="past" className="text-lg font-semibold">
                            Anteriores y sin efecto
                        </h2>
                        <ul className="divide-y rounded-lg border text-sm">
                            {past.map((reservation) => (
                                <li
                                    key={reservation.id}
                                    className="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
                                >
                                    <div>
                                        <span className="font-medium">
                                            {reservation.amenity}
                                        </span>{' '}
                                        · {formatDate(reservation.date)},{' '}
                                        {reservation.start} a {reservation.end}{' '}
                                        · {reservation.unit}
                                        {reservation.decision_note && (
                                            <div className="text-muted-foreground">
                                                Motivo:{' '}
                                                {reservation.decision_note}
                                            </div>
                                        )}
                                        {reservation.deposit_outcome && (
                                            <div
                                                className="text-muted-foreground"
                                                data-deposit-outcome
                                            >
                                                {reservation.deposit_outcome ===
                                                'returned'
                                                    ? 'La administración te devuelve la garantía.'
                                                    : `La administración retuvo la garantía${reservation.deposit_note ? `: ${reservation.deposit_note}` : '.'}`}
                                            </div>
                                        )}
                                        {reservation.refunded_amount > 0 && (
                                            <div className="text-muted-foreground">
                                                Te devolvemos{' '}
                                                {formatMoney(
                                                    reservation.refunded_amount,
                                                )}
                                                .
                                            </div>
                                        )}
                                        {reservation.kept_amount > 0 && (
                                            <div className="text-muted-foreground">
                                                La reserva pagada (
                                                {formatMoney(
                                                    reservation.kept_amount,
                                                )}
                                                ) no se devolvió.
                                            </div>
                                        )}
                                    </div>
                                    <Badge
                                        variant={
                                            STATUS_VARIANT[reservation.status]
                                        }
                                    >
                                        {reservation.status_label}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

MyReservations.layout = {
    breadcrumbs: [{ title: 'Mis reservas', href: index() }],
};
