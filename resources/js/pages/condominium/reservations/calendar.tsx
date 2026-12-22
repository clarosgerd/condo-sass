import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { ReservationsHeader } from '@/components/reservations/reservations-header';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { formatLongDay, formatMonthYear, formatShortDay } from '@/lib/format';
import { cn } from '@/lib/utils';
import { calendar as calendarRoute } from '@/routes/condominium/reservations';
import type {
    CalendarAmenity,
    CalendarItem,
    ReservationCalendar,
} from '@/types';

const HOUR_PX = 44;
const VIEWS: { value: ReservationCalendar['view']; label: string }[] = [
    { value: 'day', label: 'Día' },
    { value: 'week', label: 'Semana' },
    { value: 'month', label: 'Mes' },
];
const WEEKDAY_HEADERS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

/** "14:30" → 870; "24:00" → 1440. */
function minutes(time: string): number {
    const [hours, mins] = time.split(':').map(Number);

    return hours * 60 + mins;
}

function itemText(item: CalendarItem): string {
    if (item.kind === 'block') {
        return `Bloqueado: ${item.label}`;
    }

    return item.status === 'pending'
        ? `${item.label} (pendiente)`
        : item.status === 'awaiting_payment'
          ? `${item.label} (esperando pago)`
          : item.label;
}

function itemClass(item: CalendarItem): string {
    if (item.kind === 'block') {
        return 'border-muted-foreground/30 bg-[repeating-linear-gradient(135deg,var(--color-muted)_0_6px,transparent_6px_12px)] text-muted-foreground';
    }

    return item.status === 'pending' || item.status === 'awaiting_payment'
        ? 'border-dashed border-amber-500 bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-100'
        : 'border-primary/40 bg-primary/10 text-foreground';
}

export default function ReservationCalendarPage({
    amenities,
    amenity_id,
    calendar,
    pending,
    can,
}: {
    amenities: CalendarAmenity[];
    amenity_id: number | null;
    calendar: ReservationCalendar | null;
    pending: number;
    can: { manage: boolean };
}) {
    const amenity = amenities.find((item) => item.id === amenity_id);
    const go = (changes: { area?: number; vista?: string; fecha?: string }) =>
        router.get(
            calendarRoute().url,
            {
                area: changes.area ?? amenity_id ?? '',
                vista: changes.vista ?? calendar?.view ?? 'week',
                fecha: changes.fecha ?? calendar?.date ?? '',
            },
            { preserveScroll: true, preserveState: true },
        );

    if (calendar === null || amenity === undefined) {
        return (
            <div className="max-w-6xl space-y-6 p-4">
                <Head title="Reservas" />
                <ReservationsHeader current="calendar" canManage={false} />
                <p className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                    Todavía no hay áreas comunes para reservar.
                </p>
            </div>
        );
    }

    const title =
        calendar.view === 'day'
            ? formatLongDay(calendar.date)
            : calendar.view === 'week'
              ? `${formatShortDay(calendar.days[0].date)} al ${formatShortDay(calendar.days[6].date)} · ${formatMonthYear(calendar.days[6].date)}`
              : formatMonthYear(calendar.date);
    const itemsOf = (date: string) =>
        calendar.items.filter((item) => item.date === date);

    return (
        <>
            <Head title={`Reservas · ${amenity.name}`} />

            <div className="max-w-6xl space-y-6 p-4">
                <ReservationsHeader
                    current="calendar"
                    canManage={can.manage && amenity.is_active}
                    pending={can.manage ? pending : 0}
                    newQuery={{
                        area: amenity.id,
                        ...(calendar.view === 'day'
                            ? { fecha: calendar.date }
                            : {}),
                    }}
                />

                <div className="flex flex-wrap items-center gap-3">
                    {amenity.photo_url && (
                        <img
                            src={amenity.photo_url}
                            alt=""
                            className="size-10 rounded-md object-cover"
                        />
                    )}
                    <NativeSelect
                        aria-label="Área"
                        value={amenity.id}
                        onChange={(event) =>
                            go({ area: Number(event.target.value) })
                        }
                        className="w-56"
                    >
                        {amenities.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                                {item.is_active ? '' : ' (inactiva)'}
                            </option>
                        ))}
                    </NativeSelect>
                    <span className="text-sm text-muted-foreground">
                        {amenity.schedule}
                    </span>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Anterior"
                            onClick={() => go({ fecha: calendar.prev })}
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Siguiente"
                            onClick={() => go({ fecha: calendar.next })}
                        >
                            <ChevronRight />
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => go({ fecha: calendar.today })}
                        >
                            Hoy
                        </Button>
                        <h2
                            className="font-medium first-letter:uppercase"
                            data-calendar-title
                        >
                            {title}
                        </h2>
                    </div>
                    <div
                        role="group"
                        aria-label="Vista"
                        className="inline-flex gap-1 rounded-lg bg-muted p-1"
                    >
                        {VIEWS.map((view) => (
                            <button
                                key={view.value}
                                type="button"
                                aria-pressed={calendar.view === view.value}
                                onClick={() => go({ vista: view.value })}
                                className={cn(
                                    'rounded-md px-3 py-1 text-sm font-medium',
                                    calendar.view === view.value
                                        ? 'bg-background shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {view.label}
                            </button>
                        ))}
                    </div>
                </div>

                {calendar.view === 'month' ? (
                    <MonthGrid
                        calendar={calendar}
                        itemsOf={itemsOf}
                        openDay={(date) => go({ vista: 'day', fecha: date })}
                    />
                ) : (
                    <HourGrid calendar={calendar} itemsOf={itemsOf} />
                )}

                <p className="flex flex-wrap gap-4 text-xs text-muted-foreground">
                    <Legend
                        className={itemClass({
                            kind: 'reservation',
                            status: 'approved',
                        } as CalendarItem)}
                        label="Aprobada"
                    />
                    <Legend
                        className={itemClass({
                            kind: 'reservation',
                            status: 'pending',
                        } as CalendarItem)}
                        label="Pendiente"
                    />
                    <Legend
                        className={itemClass({ kind: 'block' } as CalendarItem)}
                        label="Bloqueado"
                    />
                </p>
            </div>
        </>
    );
}

function Legend({ className, label }: { className: string; label: string }) {
    return (
        <span className="flex items-center gap-1.5">
            <span className={cn('size-3 rounded-sm border', className)} />
            {label}
        </span>
    );
}

function HourGrid({
    calendar,
    itemsOf,
}: {
    calendar: ReservationCalendar;
    itemsOf: (date: string) => CalendarItem[];
}) {
    const { from, to } = calendar.hours;
    const hours = Array.from({ length: to - from }, (_, index) => from + index);
    const height = (to - from) * HOUR_PX;
    // Un bloqueo de días enteros se recorta a las horas que se muestran.
    const clamp = (time: string) =>
        Math.min(Math.max(minutes(time), from * 60), to * 60);
    const top = (time: string) => ((clamp(time) - from * 60) / 60) * HOUR_PX;

    return (
        <div className="overflow-x-auto rounded-lg border">
            <div
                className={cn(
                    'grid',
                    calendar.view === 'week' && 'min-w-[720px]',
                )}
                style={{
                    gridTemplateColumns: `3.5rem repeat(${calendar.days.length}, minmax(0, 1fr))`,
                }}
            >
                <div className="border-b" />
                {calendar.days.map((day) => (
                    <div
                        key={day.date}
                        className={cn(
                            'border-b border-l px-2 py-2 text-center text-sm font-medium first-letter:uppercase',
                            day.date === calendar.today && 'text-primary',
                        )}
                    >
                        {calendar.view === 'day'
                            ? formatLongDay(day.date)
                            : formatShortDay(day.date)}
                    </div>
                ))}

                <div className="relative" style={{ height }}>
                    {hours.map((hour) => (
                        <div
                            key={hour}
                            className="absolute right-2 -translate-y-2 text-xs text-muted-foreground"
                            style={{ top: (hour - from) * HOUR_PX }}
                        >
                            {hour > from
                                ? `${String(hour).padStart(2, '0')}:00`
                                : ''}
                        </div>
                    ))}
                </div>
                {calendar.days.map((day) => (
                    <div
                        key={day.date}
                        className="relative border-l"
                        style={{ height }}
                        data-day={day.date}
                    >
                        {hours.map((hour) => (
                            <div
                                key={hour}
                                className="absolute inset-x-0 border-t border-border/60"
                                style={{ top: (hour - from) * HOUR_PX }}
                            />
                        ))}
                        {itemsOf(day.date).map((item) => (
                            <div
                                key={`${item.kind}-${item.id}-${item.date}`}
                                data-item={item.kind}
                                title={`${item.start} a ${item.end} · ${itemText(item)}${item.detail ? ` · ${item.detail}` : ''}`}
                                className={cn(
                                    'absolute overflow-hidden rounded-md border px-1.5 py-0.5 text-xs leading-tight',
                                    item.kind === 'block'
                                        ? 'inset-x-0 z-0'
                                        : 'inset-x-1.5 z-10',
                                    itemClass(item),
                                )}
                                style={{
                                    top: top(item.start),
                                    height: Math.max(
                                        top(item.end) - top(item.start),
                                        18,
                                    ),
                                }}
                            >
                                <div className="font-medium">
                                    {item.start}–{item.end}
                                </div>
                                <div className="truncate">{itemText(item)}</div>
                                {calendar.view === 'day' && item.detail && (
                                    <div className="truncate opacity-80">
                                        {item.detail}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                ))}
            </div>
        </div>
    );
}

function MonthGrid({
    calendar,
    itemsOf,
    openDay,
}: {
    calendar: ReservationCalendar;
    itemsOf: (date: string) => CalendarItem[];
    openDay: (date: string) => void;
}) {
    return (
        <div className="overflow-hidden rounded-lg border">
            <div className="grid grid-cols-7 border-b bg-muted/50 text-center text-xs font-medium text-muted-foreground">
                {WEEKDAY_HEADERS.map((day) => (
                    <div key={day} className="py-2">
                        {day}
                    </div>
                ))}
            </div>
            <div className="grid grid-cols-7">
                {calendar.days.map((day, index) => {
                    const items = itemsOf(day.date);

                    return (
                        <button
                            key={day.date}
                            type="button"
                            onClick={() => openDay(day.date)}
                            data-day={day.date}
                            aria-label={`Ver el ${formatLongDay(day.date)}`}
                            className={cn(
                                'flex min-h-24 flex-col gap-1 border-b p-1.5 text-left hover:bg-muted/40',
                                index % 7 !== 0 && 'border-l',
                                !day.in_range &&
                                    'bg-muted/30 text-muted-foreground',
                            )}
                        >
                            <span
                                className={cn(
                                    'self-start rounded-full px-1.5 text-xs font-medium',
                                    day.date === calendar.today &&
                                        'bg-primary text-primary-foreground',
                                )}
                            >
                                {Number(day.date.slice(8))}
                            </span>
                            {items.slice(0, 3).map((item) => (
                                <span
                                    key={`${item.kind}-${item.id}`}
                                    data-item={item.kind}
                                    className={cn(
                                        'truncate rounded border px-1 text-[11px] leading-4',
                                        itemClass(item),
                                    )}
                                >
                                    {item.kind === 'block'
                                        ? itemText(item)
                                        : `${item.start} ${itemText(item)}`}
                                </span>
                            ))}
                            {items.length > 3 && (
                                <span className="text-[11px] text-muted-foreground">
                                    y {items.length - 3} más
                                </span>
                            )}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

ReservationCalendarPage.layout = {
    breadcrumbs: [{ title: 'Reservas', href: calendarRoute() }],
};
