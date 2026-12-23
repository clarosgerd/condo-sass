import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatShortDay } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index, week } from '@/routes/condominium/staff';

type Slot = {
    key: string;
    name: string;
    position_label: string;
    starts_at: string;
    ends_at: string;
    overnight: boolean;
    tolerance_minutes: number;
    absence: string | null;
    replacement: string | null;
};

/** PE2 (PER-03): la grilla semanal de turnos del condominio, con quién falta y quién cubre. */
export default function StaffWeek({
    week: monday,
    previous,
    next,
    today,
    days,
}: {
    week: string;
    previous: string;
    next: string;
    today: string;
    days: { date: string; slots: Slot[] }[];
}) {
    const empty = days.every((day) => day.slots.length === 0);

    return (
        <>
            <Head title="Turnos de la semana" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Turnos de la semana"
                        description={`Del ${formatDate(monday)} al ${formatDate(days[6]?.date ?? monday)}. Los turnos los define la administradora en cada asignación.`}
                    />
                    <div className="flex items-center gap-2">
                        <Button size="icon" variant="outline" asChild>
                            <Link
                                href={week({ query: { week: previous } })}
                                aria-label="Semana anterior"
                            >
                                <ChevronLeft />
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={week()}>Esta semana</Link>
                        </Button>
                        <Button size="icon" variant="outline" asChild>
                            <Link
                                href={week({ query: { week: next } })}
                                aria-label="Semana siguiente"
                            >
                                <ChevronRight />
                            </Link>
                        </Button>
                    </div>
                </div>

                {empty && (
                    <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                        No hay turnos cargados para esta semana.
                    </p>
                )}

                <div className="grid gap-3 lg:grid-cols-7">
                    {days.map((day) => (
                        <section
                            key={day.date}
                            className={cn(
                                'space-y-2 rounded-lg border p-3',
                                day.date === today && 'border-primary',
                            )}
                            data-day={day.date}
                        >
                            <h2 className="text-sm font-medium capitalize">
                                {formatShortDay(day.date)}
                            </h2>
                            {day.slots.length === 0 && (
                                <p className="text-xs text-muted-foreground">
                                    —
                                </p>
                            )}
                            {day.slots.map((slot) => (
                                <div
                                    key={slot.key}
                                    className={cn(
                                        'space-y-1 rounded-md bg-muted/50 p-2 text-xs',
                                        slot.absence && 'bg-destructive/10',
                                    )}
                                    data-slot={slot.name}
                                >
                                    <p className="font-medium">
                                        {slot.starts_at}–{slot.ends_at}
                                        {slot.overnight && ' (+1)'}
                                    </p>
                                    <p
                                        className={cn(
                                            slot.absence && 'line-through',
                                        )}
                                    >
                                        {slot.name}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {slot.position_label}
                                    </p>
                                    {slot.absence && (
                                        <Badge variant="destructive">
                                            {slot.absence}
                                        </Badge>
                                    )}
                                    {slot.absence && (
                                        <p data-replacement>
                                            {slot.replacement
                                                ? `Cubre ${slot.replacement}`
                                                : 'Sin reemplazo'}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </section>
                    ))}
                </div>
            </div>
        </>
    );
}

StaffWeek.layout = {
    breadcrumbs: [
        { title: 'Personal', href: index() },
        { title: 'Turnos de la semana', href: week() },
    ],
};
