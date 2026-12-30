import { Head, Link, router } from '@inertiajs/react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney, formatNumber } from '@/lib/format';
import { index as expenseList } from '@/routes/condominium/billing/expenses';
import {
    expenses as expensesReport,
    purchaseBookSiat,
} from '@/routes/condominium/billing/reports';

type Line = {
    id: number | null;
    name: string;
    count: number;
    amount: number;
    /** En puntos básicos: 2550 = 25,50 %. */
    share: number;
};

/** RE7: una factura que el SIAT rechazaría, con el porqué. */
type SiatIssue = {
    expense: string;
    invoice: string | null;
    problems: string[];
};

export default function ExpensesReport({
    filters,
    suppliers,
    accounts,
    totals,
    siat,
}: {
    filters: { from: string; to: string };
    suppliers: Line[];
    accounts: Line[];
    totals: { count: number; amount: number };
    siat: { invoices: number; issues: SiatIssue[] };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const go = (changes: Partial<typeof filters>) =>
        router.get(
            expensesReport({ query: { ...filters, ...changes } }).url,
            {},
            { preserveScroll: true },
        );

    const table = (
        title: string,
        lines: Line[],
        by: 'supplier' | 'account',
        empty: string,
    ) => (
        <section className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-medium">{title}</h2>
                <ExportMenu
                    type="billing.expense-breakdown"
                    filters={{ ...filters, by }}
                />
            </div>
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50">
                        <tr>
                            <th className="px-4 py-2 text-left font-medium">
                                {by === 'supplier' ? 'Proveedor' : 'Cuenta'}
                            </th>
                            <th className="px-4 py-2 text-right font-medium">
                                Egresos
                            </th>
                            <th className="px-4 py-2 text-right font-medium">
                                Monto
                            </th>
                            <th className="px-4 py-2 text-right font-medium">
                                %
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {lines.length === 0 && (
                            <tr className="border-t">
                                <td
                                    colSpan={4}
                                    className="px-4 py-6 text-center text-muted-foreground"
                                >
                                    {empty}
                                </td>
                            </tr>
                        )}
                        {lines.map((line) => (
                            <tr
                                key={line.id ?? 'none'}
                                className="border-t"
                                data-line={line.name}
                            >
                                <td className="px-4 py-2">
                                    {line.id === null ? (
                                        <span className="text-muted-foreground">
                                            {line.name}
                                        </span>
                                    ) : (
                                        <Link
                                            href={expenseList({
                                                query: {
                                                    ...filters,
                                                    [by]: line.id,
                                                },
                                            })}
                                            className="hover:underline"
                                        >
                                            {line.name}
                                        </Link>
                                    )}
                                </td>
                                <td className="px-4 py-2 text-right">
                                    {line.count}
                                </td>
                                <td className="px-4 py-2 text-right whitespace-nowrap">
                                    {formatMoney(line.amount, currency)}
                                </td>
                                <td className="px-4 py-2 text-right whitespace-nowrap">
                                    {formatNumber(line.share / 100, 1)} %
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );

    return (
        <>
            <Head title="Gastos por proveedor y por cuenta" />

            <div className="max-w-4xl space-y-8 p-4">
                <div className="space-y-4">
                    <Heading
                        title="Gastos por proveedor y por cuenta"
                        description="Los egresos registrados en el rango, sin los anulados. Cada fila abre sus egresos, con los comprobantes."
                    />
                    <div className="flex flex-wrap items-end gap-3">
                        <label className="space-y-1 text-sm">
                            <span className="text-muted-foreground">Desde</span>
                            <Input
                                type="date"
                                value={filters.from}
                                onChange={(event) =>
                                    event.target.value &&
                                    go({ from: event.target.value })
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
                                    go({ to: event.target.value })
                                }
                                className="w-44"
                            />
                        </label>
                        <p
                            className="pb-2 text-sm whitespace-nowrap"
                            data-total
                        >
                            {totals.count === 1
                                ? '1 egreso'
                                : `${totals.count} egresos`}{' '}
                            · {formatMoney(totals.amount, currency)}
                        </p>
                    </div>
                </div>

                {table(
                    'Por proveedor',
                    suppliers,
                    'supplier',
                    'No hay egresos en el rango.',
                )}
                {table(
                    'Por cuenta',
                    accounts,
                    'account',
                    'No hay egresos en el rango.',
                )}

                <section className="space-y-2 rounded-lg border p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-medium">Libro de compras</h2>
                        <ExportMenu
                            type="billing.purchase-book"
                            filters={filters}
                        />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Para el contador: los egresos del rango con número de
                        factura, con las columnas del Registro de Compras del
                        SIAT. Los importes que no se cargan van en 0 y el
                        crédito fiscal es el 13 % del total.
                    </p>
                    <div className="flex flex-wrap items-center gap-3 pt-2">
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            disabled={siat.invoices === 0}
                        >
                            <a
                                href={purchaseBookSiat({ query: filters }).url}
                                data-siat
                            >
                                Archivo para el SIAT
                            </a>
                        </Button>
                        <span className="text-sm text-muted-foreground">
                            {siat.invoices === 1
                                ? '1 factura'
                                : `${formatNumber(siat.invoices)} facturas`}
                            . Solo los encabezados de la plantilla y una fila
                            por factura, para subir por Registro Masivo.
                        </span>
                    </div>
                    {siat.issues.length > 0 && (
                        <div
                            className="space-y-2 rounded-md border border-destructive/40 p-3 text-sm"
                            data-siat-issues
                        >
                            <p className="font-medium text-destructive">
                                {siat.issues.length === 1
                                    ? '1 factura que el SIAT rechazaría'
                                    : `${siat.issues.length} facturas que el SIAT rechazaría`}
                                . Salen igual en el archivo: corregilas ahí o
                                sacalas antes de subir.
                            </p>
                            <ul className="space-y-1">
                                {siat.issues.map((issue) => (
                                    <li key={issue.expense}>
                                        <span className="font-medium">
                                            {issue.expense}
                                        </span>
                                        {issue.invoice &&
                                            ` · factura ${issue.invoice}`}
                                        : {issue.problems.join(' ')}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

ExpensesReport.layout = {
    breadcrumbs: [
        { title: 'Egresos', href: expenseList() },
        { title: 'Gastos por proveedor', href: expensesReport() },
    ],
};
