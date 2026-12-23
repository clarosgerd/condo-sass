import type { ReactNode } from 'react';
import { Input } from '@/components/ui/input';

export type RangeFilters = { from: string; to: string };

/** RE5: el "Desde / Hasta" de los reportes de un rango, con un resumen a la derecha. */
export function DateRange({
    filters,
    onChange,
    children,
}: {
    filters: RangeFilters;
    onChange: (changes: Partial<RangeFilters>) => void;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-end gap-3">
            <label className="space-y-1 text-sm">
                <span className="text-muted-foreground">Desde</span>
                <Input
                    type="date"
                    value={filters.from}
                    onChange={(event) =>
                        event.target.value &&
                        onChange({ from: event.target.value })
                    }
                    className="w-44"
                />
            </label>
            <label className="space-y-1 text-sm">
                <span className="text-muted-foreground">Hasta</span>
                <Input
                    type="date"
                    value={filters.to}
                    onChange={(event) =>
                        event.target.value &&
                        onChange({ to: event.target.value })
                    }
                    className="w-44"
                />
            </label>
            {children}
        </div>
    );
}

export type Column<T> = {
    label: string;
    value: (row: T) => ReactNode;
    align?: 'left' | 'right';
};

/** RE5: una tabla de reporte, con un título, la exportación y una fila de total opcional. */
export function ReportTable<T>({
    title,
    action,
    columns,
    rows,
    rowKey,
    empty,
    total,
}: {
    title: string;
    action?: ReactNode;
    columns: Column<T>[];
    rows: T[];
    rowKey: (row: T) => string | number;
    empty: string;
    total?: T;
}) {
    const cell = (column: Column<T>) =>
        `px-4 py-2 ${column.align === 'right' ? 'text-right whitespace-nowrap' : 'text-left'}`;

    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-medium">{title}</h2>
                {action}
            </div>
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50">
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.label}
                                    className={`${cell(column)} font-medium`}
                                >
                                    {column.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr className="border-t">
                                <td
                                    colSpan={columns.length}
                                    className="px-4 py-6 text-center text-muted-foreground"
                                >
                                    {empty}
                                </td>
                            </tr>
                        )}
                        {rows.map((row) => (
                            <tr
                                key={rowKey(row)}
                                className="border-t"
                                data-row={rowKey(row)}
                            >
                                {columns.map((column) => (
                                    <td
                                        key={column.label}
                                        className={cell(column)}
                                    >
                                        {column.value(row)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                    {total !== undefined && rows.length > 0 && (
                        <tfoot>
                            <tr className="border-t bg-muted/30 font-medium">
                                {columns.map((column) => (
                                    <td
                                        key={column.label}
                                        className={cell(column)}
                                    >
                                        {column.value(total)}
                                    </td>
                                ))}
                            </tr>
                        </tfoot>
                    )}
                </table>
            </div>
        </section>
    );
}
