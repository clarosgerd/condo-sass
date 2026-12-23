import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { coverage, formatWorked } from '@/lib/staff';
import type { AttendanceCounts } from '@/lib/staff';

/** PE4: el período del reporte (desde y hasta, hasta hoy). Navega con ?desde=&hasta=. */
export function ReportPeriod({
    url,
    from,
    to,
    today,
    maxDays,
}: {
    url: string;
    from: string;
    to: string;
    today: string;
    maxDays: number;
}) {
    const [range, setRange] = useState({ from, to });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            url,
            { desde: range.from, hasta: range.to },
            { preserveScroll: true },
        );
    };

    return (
        <form
            onSubmit={submit}
            className="flex flex-wrap items-end gap-3"
            data-form="period"
        >
            <Field id="period-from" label="Desde">
                <Input
                    id="period-from"
                    type="date"
                    value={range.from}
                    max={range.to}
                    onChange={(event) =>
                        setRange({ ...range, from: event.target.value })
                    }
                    required
                />
            </Field>
            <Field id="period-to" label="Hasta">
                <Input
                    id="period-to"
                    type="date"
                    value={range.to}
                    max={today}
                    onChange={(event) =>
                        setRange({ ...range, to: event.target.value })
                    }
                    required
                />
            </Field>
            <Button type="submit" variant="outline">
                Ver
            </Button>
            <p className="w-full text-xs text-muted-foreground">
                Hasta {maxDays} días. Los turnos que todavía no empezaron no
                cuentan.
            </p>
        </form>
    );
}

/** PE4: los números grandes del reporte. */
export function ReportTotals({
    items,
}: {
    items: { label: string; value: string; hint?: string }[];
}) {
    return (
        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4" data-totals>
            {items.map((item) => (
                <div key={item.label} className="rounded-lg border p-3">
                    <dt className="text-xs text-muted-foreground">
                        {item.label}
                    </dt>
                    <dd className="text-xl font-semibold tabular-nums">
                        {item.value}
                    </dd>
                    {item.hint && (
                        <dd className="text-xs text-muted-foreground">
                            {item.hint}
                        </dd>
                    )}
                </div>
            ))}
        </dl>
    );
}

/** PE4: "85 %", o una raya si no hubo turnos. */
export function percent(counts: { shifts: number; covered: number }): string {
    const value = coverage(counts);

    return value === null ? '—' : `${value} %`;
}

/** PE4: la tabla de conteos, por puesto, persona o condominio. */
export function CountsTable({
    rows,
    first,
}: {
    rows: {
        key: string;
        label: string;
        sub?: string;
        counts: AttendanceCounts;
    }[];
    first: string;
}) {
    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm" data-counts={first}>
                <thead className="text-left text-muted-foreground">
                    <tr className="border-b">
                        <th className="px-3 py-2 font-normal">{first}</th>
                        <th className="px-3 py-2 text-right font-normal">
                            Turnos
                        </th>
                        <th className="px-3 py-2 text-right font-normal">
                            Cubiertos
                        </th>
                        <th className="px-3 py-2 text-right font-normal">
                            Tarde
                        </th>
                        <th className="px-3 py-2 text-right font-normal">
                            Ausente
                        </th>
                        <th className="px-3 py-2 text-right font-normal">
                            Falta
                        </th>
                        <th className="px-3 py-2 text-right font-normal">
                            Horas
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rows.map((row) => (
                        <tr key={row.key}>
                            <td className="px-3 py-2">
                                {row.label}
                                {row.sub && (
                                    <span className="block text-xs text-muted-foreground">
                                        {row.sub}
                                    </span>
                                )}
                            </td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {row.counts.shifts}
                            </td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {percent(row.counts)}
                            </td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {row.counts.late}
                            </td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {row.counts.absent}
                            </td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {row.counts.excused}
                            </td>
                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                                {formatWorked(row.counts.worked_minutes)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
