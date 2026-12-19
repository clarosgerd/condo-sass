import { Badge } from '@/components/ui/badge';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatTime } from '@/lib/format';

export type EnteredVisit = {
    id: number;
    name: string | null;
    type_label: string;
    unit: string | null;
    point: string;
    entered_at: string;
    exited_at: string | null;
    off_schedule: boolean;
};

/** Q2 (ACC-12): los ingresos que ve el residente. */
export function EnteredVisits({ rows }: { rows: EnteredVisit[] }) {
    const { timezone } = useTenant();

    const exit = (row: EnteredVisit) => {
        if (row.exited_at === null) {
            return null;
        }

        // Si salió el mismo día, alcanza con la hora.
        const sameDay =
            formatDate(row.entered_at, timezone) ===
            formatDate(row.exited_at, timezone);

        return sameDay
            ? formatTime(row.exited_at, timezone)
            : formatDateTime(row.exited_at, timezone);
    };

    return (
        <ul className="divide-y rounded-lg border">
            {rows.map((row) => (
                <li
                    key={row.id}
                    className="flex flex-wrap items-start justify-between gap-x-3 gap-y-2 px-4 py-3 text-sm"
                >
                    <div className="min-w-0 flex-1 basis-52 space-y-1">
                        <p className="font-medium break-words">
                            {row.name ?? 'Visita sin nombre'}
                        </p>
                        <p className="text-muted-foreground">
                            {[row.type_label, row.unit, row.point]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                        <p className="text-muted-foreground tabular-nums">
                            Entró {formatDateTime(row.entered_at, timezone)}
                            {row.exited_at !== null && ` · Salió ${exit(row)}`}
                        </p>
                    </div>
                    <div className="flex shrink-0 flex-wrap gap-2">
                        {row.off_schedule && (
                            <Badge variant="outline">Fuera de horario</Badge>
                        )}
                        {row.exited_at === null && <Badge>Adentro</Badge>}
                    </div>
                </li>
            ))}
        </ul>
    );
}
