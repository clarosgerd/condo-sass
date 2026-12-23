import { Head, Link } from '@inertiajs/react';
import { CalendarCheck, Plus } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatMoney, formatMonthYear } from '@/lib/format';
import { index as expenses } from '@/routes/condominium/billing/expenses';
import {
    create,
    edit,
    index,
    load,
} from '@/routes/condominium/billing/fixed-expenses';
import type { ExpenseTemplateRow } from '@/types';

export default function FixedExpensesIndex({
    templates,
    period,
    pending,
    monthly_total,
    can,
}: {
    templates: ExpenseTemplateRow[];
    period: string;
    pending: number;
    monthly_total: number;
    can: { manage: boolean; load: boolean };
}) {
    const month = formatMonthYear(`${period}-01`);

    return (
        <>
            <Head title="Gastos fijos" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Gastos fijos"
                        description="Los gastos que se repiten cada mes, como sueldos, limpieza o servicios. Cada mes se revisan y se confirman en la carga: nada se registra solo."
                    />
                    <div className="flex flex-wrap gap-2">
                        {can.load && templates.length > 0 && (
                            <Button variant="outline" asChild>
                                <Link href={load({ query: { period } })}>
                                    <CalendarCheck />
                                    Cargar {month}
                                </Link>
                            </Button>
                        )}
                        {can.manage && (
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus />
                                    Nuevo gasto fijo
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {templates.length > 0 && (
                    <p className="text-sm text-muted-foreground" data-summary>
                        {formatMoney(monthly_total)} por mes en gastos fijos
                        activos.{' '}
                        {pending === 0
                            ? `Los de ${month} ya están cargados.`
                            : pending === 1
                              ? `Falta cargar 1 en ${month}.`
                              : `Faltan cargar ${pending} en ${month}.`}
                    </p>
                )}

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50">
                            <tr className="text-left">
                                <th className="px-4 py-2 font-medium">Día</th>
                                <th className="px-4 py-2 font-medium">
                                    Detalle
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Cuenta
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Proveedor
                                </th>
                                <th className="px-4 py-2 font-medium">Forma</th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Monto
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Egresos
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {templates.length === 0 && (
                                <tr className="border-t">
                                    <td
                                        colSpan={7}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        Todavía no hay gastos fijos.
                                    </td>
                                </tr>
                            )}
                            {templates.map((row) => (
                                <tr
                                    key={row.id}
                                    className="border-t"
                                    data-template-row={row.description}
                                >
                                    <td className="px-4 py-2">{row.day}</td>
                                    <td className="px-4 py-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            {can.manage ? (
                                                <Link
                                                    href={edit(row.id)}
                                                    className="font-medium hover:underline"
                                                >
                                                    {row.description}
                                                </Link>
                                            ) : (
                                                <span className="font-medium">
                                                    {row.description}
                                                </span>
                                            )}
                                            {!row.is_active && (
                                                <Badge variant="outline">
                                                    Inactivo
                                                </Badge>
                                            )}
                                        </div>
                                        {row.staff_member && (
                                            <p className="text-xs text-muted-foreground">
                                                Sueldo de {row.staff_member}
                                            </p>
                                        )}
                                    </td>
                                    <td className="px-4 py-2">{row.account}</td>
                                    <td className="px-4 py-2">
                                        {row.supplier ?? '—'}
                                    </td>
                                    <td className="px-4 py-2">
                                        {row.method_label}
                                    </td>
                                    <td className="px-4 py-2 text-right whitespace-nowrap">
                                        {formatMoney(row.amount)}
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        {row.expenses_count}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

FixedExpensesIndex.layout = {
    breadcrumbs: [
        { title: 'Egresos', href: expenses() },
        { title: 'Gastos fijos', href: index() },
    ],
};
