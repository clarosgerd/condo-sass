import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import { CancelReservationDialog } from '@/components/reservations/cancel-reservation-dialog';
import { CloseDeposit } from '@/components/reservations/close-deposit';
import { ConfirmPayment } from '@/components/reservations/confirm-payment';
import { DecideReservation } from '@/components/reservations/decide-reservation';
import { ReservationsHeader } from '@/components/reservations/reservations-header';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { create as registerPayment } from '@/routes/condominium/billing/payments';
import { calendar, index } from '@/routes/condominium/reservations';
import type { Option, Paginated, Reservation } from '@/types';

type Filters = ListingFilters & {
    status: string;
    area: number | null;
    unit: number | null;
    from: string | null;
    to: string | null;
};

const STATUS_VARIANT: Record<
    Reservation['status'],
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    pending: 'outline',
    awaiting_payment: 'outline',
    approved: 'default',
    rejected: 'destructive',
    cancelled: 'secondary',
};

export default function Reservations({
    reservations,
    filters,
    amenities,
    units,
    statuses,
    pending,
    awaiting_payment,
    deposits_to_close,
    can,
}: {
    reservations: Paginated<Reservation>;
    filters: Filters;
    amenities: Option[];
    units: Option[];
    statuses: Option[];
    pending: number;
    awaiting_payment: number;
    deposits_to_close: number;
    can: { manage: boolean };
}) {
    const url = index().url;
    const apply = useListing(url, filters);
    const filtered =
        filters.status !== 'upcoming' ||
        filters.area !== null ||
        filters.unit !== null ||
        filters.from !== null ||
        filters.to !== null;

    const columns: Column<Reservation>[] = [
        {
            key: 'starts_at',
            label: 'Cuándo',
            sortable: true,
            className: 'whitespace-nowrap',
            render: (row) => (
                <div>
                    <div className="font-medium">{formatDate(row.date)}</div>
                    <div className="text-muted-foreground">
                        {row.start} a {row.end}
                    </div>
                </div>
            ),
        },
        { key: 'amenity', label: 'Área', render: (row) => row.amenity },
        {
            key: 'unit',
            label: 'Vivienda',
            render: (row) => (
                <div>
                    <div>{row.unit}</div>
                    {row.requester && (
                        <div className="text-xs text-muted-foreground">
                            {row.requester}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'note',
            label: 'Nota',
            render: (row) => (
                <div className="max-w-64 text-muted-foreground">
                    {row.note ?? '—'}
                    {row.decision_note && (
                        <div className="text-xs">
                            Motivo: {row.decision_note}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Estado',
            render: (row) => (
                <div className="space-y-1">
                    <Badge variant={STATUS_VARIANT[row.status]}>
                        {row.status_label}
                    </Badge>
                    {row.no_charge && (
                        <div className="text-xs text-muted-foreground">
                            Sin cobro
                        </div>
                    )}
                    {row.status === 'awaiting_payment' && (
                        <div className="text-xs whitespace-nowrap text-muted-foreground">
                            Falta {formatMoney(row.amount_to_confirm)}
                        </div>
                    )}
                    {row.deposit_outcome_label && (
                        <div className="text-xs text-muted-foreground">
                            Garantía {row.deposit_outcome_label.toLowerCase()}
                            {row.deposit_note && `: ${row.deposit_note}`}
                        </div>
                    )}
                </div>
            ),
        },
        ...(can.manage
            ? [
                  {
                      key: 'actions',
                      label: '',
                      align: 'right' as const,
                      render: (row: Reservation) =>
                          row.status === 'pending' &&
                          new Date(row.ends_at) > new Date() ? (
                              <DecideReservation reservation={row} />
                          ) : row.status === 'awaiting_payment' &&
                            new Date(row.ends_at) > new Date() ? (
                              <div className="flex justify-end gap-1">
                                  {row.has_charges ? (
                                      <Button size="sm" asChild>
                                          <Link
                                              href={registerPayment({
                                                  query: {
                                                      unidad: row.unit_id,
                                                  },
                                              })}
                                              aria-label={`Registrar el pago de ${row.unit}`}
                                          >
                                              Registrar pago
                                          </Link>
                                      </Button>
                                  ) : (
                                      <ConfirmPayment reservation={row} />
                                  )}
                                  <CancelReservationDialog reservation={row} />
                              </div>
                          ) : row.status === 'approved' &&
                            new Date(row.ends_at) > new Date() ? (
                              <CancelReservationDialog reservation={row} />
                          ) : row.deposit_to_close ? (
                              <CloseDeposit reservation={row} />
                          ) : null,
                  },
              ]
            : []),
    ];

    return (
        <>
            <Head title="Reservas" />

            <div className="max-w-6xl space-y-6 p-4">
                <ReservationsHeader
                    current="list"
                    canManage={can.manage}
                    pending={
                        can.manage && filters.status !== 'pending' ? pending : 0
                    }
                    awaitingPayment={
                        can.manage && filters.status !== 'awaiting_payment'
                            ? awaiting_payment
                            : 0
                    }
                    depositsToClose={
                        can.manage && filters.status !== 'deposit'
                            ? deposits_to_close
                            : 0
                    }
                />

                <DataTable
                    url={url}
                    rows={reservations}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.id}
                    searchPlaceholder="Buscar en la nota"
                    emptyMessage="No hay reservas próximas."
                    filteredMessage="Ninguna reserva coincide con el filtro."
                    filtered={filtered}
                    toolbar={
                        <div className="flex flex-wrap gap-2">
                            <NativeSelect
                                aria-label="Estado"
                                value={filters.status}
                                onChange={(event) =>
                                    apply({ status: event.target.value })
                                }
                                className="w-36"
                            >
                                {statuses.map((status) => (
                                    <option
                                        key={status.value}
                                        value={status.value}
                                    >
                                        {status.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <NativeSelect
                                aria-label="Área"
                                value={filters.area ?? ''}
                                onChange={(event) =>
                                    apply({ area: event.target.value })
                                }
                                className="w-44"
                            >
                                <option value="">Todas las áreas</option>
                                {amenities.map((amenity) => (
                                    <option
                                        key={amenity.value}
                                        value={amenity.value}
                                    >
                                        {amenity.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <NativeSelect
                                aria-label="Vivienda"
                                value={filters.unit ?? ''}
                                onChange={(event) =>
                                    apply({ unit: event.target.value })
                                }
                                className="w-36"
                            >
                                <option value="">Cualquier vivienda</option>
                                {units.map((unit) => (
                                    <option key={unit.value} value={unit.value}>
                                        {unit.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <Input
                                type="date"
                                aria-label="Desde el día"
                                value={filters.from ?? ''}
                                onChange={(event) =>
                                    apply({ from: event.target.value })
                                }
                                className="w-40"
                            />
                            <Input
                                type="date"
                                aria-label="Hasta el día"
                                value={filters.to ?? ''}
                                onChange={(event) =>
                                    apply({ to: event.target.value })
                                }
                                className="w-40"
                            />
                        </div>
                    }
                />
            </div>
        </>
    );
}

Reservations.layout = {
    breadcrumbs: [
        { title: 'Reservas', href: calendar() },
        { title: 'Lista', href: index() },
    ],
};
