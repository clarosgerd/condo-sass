import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Fragment } from 'react';
import type { ReactNode } from 'react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney, formatShortMonth } from '@/lib/format';
import { cn } from '@/lib/utils';
import { incomeExpenses } from '@/routes/condominium/billing/reports';

type Line = { values: number[]; total: number; previous: number };
type AccountLine = Line & { account_id: number; account: string };

export default function IncomeExpenses({
    year,
    current_year,
    months,
    income,
    credit,
    refunds,
    income_total,
    custody,
    expenses,
    expense_total,
    result,
}: {
    year: number;
    current_year: number;
    months: string[];
    income: AccountLine[];
    credit: Line;
    refunds: Line;
    income_total: Line;
    custody: AccountLine[];
    expenses: AccountLine[];
    expense_total: Line;
    result: Line;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const money = (amount: number) =>
        amount === 0 ? '—' : formatMoney(amount, currency);
    const go = (next: number) =>
        router.get(
            incomeExpenses({ query: { year: next } }).url,
            {},
            { preserveScroll: true },
        );

    const row = (
        label: ReactNode,
        line: Line,
        options: { strong?: boolean; data?: string } = {},
    ) => (
        <tr
            className={cn('border-t', options.strong && 'font-medium')}
            data-line={options.data}
        >
            <th
                scope="row"
                className="sticky left-0 bg-background px-3 py-2 text-left font-[inherit] whitespace-nowrap"
            >
                {label}
            </th>
            {line.values.map((value, i) => (
                <td
                    key={months[i]}
                    className="px-3 py-2 text-right whitespace-nowrap tabular-nums"
                >
                    {money(value)}
                </td>
            ))}
            <td className="px-3 py-2 text-right font-medium whitespace-nowrap tabular-nums">
                {money(line.total)}
            </td>
            <td className="px-3 py-2 text-right whitespace-nowrap text-muted-foreground tabular-nums">
                {money(line.previous)}
            </td>
        </tr>
    );

    const section = (title: string) => (
        <tr className="border-t bg-muted/30">
            <th
                scope="rowgroup"
                colSpan={months.length + 3}
                className="sticky left-0 px-3 py-2 text-left font-medium"
            >
                {title}
            </th>
        </tr>
    );

    return (
        <>
            <Head title={`Ingresos y egresos ${year}`} />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={`Ingresos y egresos ${year}`}
                        description="Lo que entró y salió de caja cada mes. Ingresos: lo que los abonos del mes pagaron de cada cuenta, más lo que quedó a cuenta, menos los reintegros. Egresos: los registrados, sin los anulados."
                    />
                    <div className="flex items-center gap-2">
                        <div className="flex items-center gap-1">
                            <Button
                                variant="outline"
                                size="icon"
                                onClick={() => go(year - 1)}
                                aria-label="Año anterior"
                            >
                                <ChevronLeft />
                            </Button>
                            <span className="w-14 text-center font-medium">
                                {year}
                            </span>
                            <Button
                                variant="outline"
                                size="icon"
                                onClick={() => go(year + 1)}
                                disabled={year >= current_year}
                                aria-label="Año siguiente"
                            >
                                <ChevronRight />
                            </Button>
                        </div>
                        <ExportMenu
                            type="billing.income-expenses"
                            filters={{ year }}
                        />
                    </div>
                </div>

                <dl className="grid gap-4 text-sm sm:grid-cols-3">
                    {[
                        ['Ingresos', income_total.total, 'income'],
                        ['Egresos', expense_total.total, 'expenses'],
                        ['Resultado', result.total, 'result'],
                    ].map(([label, amount, key]) => (
                        <div
                            key={key}
                            className="rounded-lg border p-4"
                            data-summary={key}
                        >
                            <dt className="text-muted-foreground">
                                {label} {year}
                            </dt>
                            <dd
                                className={cn(
                                    'text-2xl font-semibold whitespace-nowrap',
                                    key === 'result' &&
                                        (amount as number) < 0 &&
                                        'text-destructive',
                                )}
                            >
                                {formatMoney(amount as number, currency)}
                            </dd>
                        </div>
                    ))}
                </dl>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50">
                            <tr>
                                <th className="sticky left-0 bg-muted px-3 py-2 text-left font-medium">
                                    Concepto
                                </th>
                                {months.map((month) => (
                                    <th
                                        key={month}
                                        className="px-3 py-2 text-right font-medium capitalize"
                                    >
                                        {formatShortMonth(`${month}-01`)}
                                    </th>
                                ))}
                                <th className="px-3 py-2 text-right font-medium">
                                    Total
                                </th>
                                <th className="px-3 py-2 text-right font-medium whitespace-nowrap">
                                    {year - 1}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {section('Ingresos')}
                            {income.map((line) => (
                                <Fragment key={line.account_id}>
                                    {row(line.account, line, {
                                        data: line.account,
                                    })}
                                </Fragment>
                            ))}
                            {row('A cuenta (saldo a favor)', credit, {
                                data: 'credit',
                            })}
                            {row('Reintegros', refunds, { data: 'refunds' })}
                            {row('Total ingresos', income_total, {
                                strong: true,
                                data: 'income_total',
                            })}
                            {section('Egresos')}
                            {expenses.length === 0 && (
                                <tr className="border-t">
                                    <td
                                        colSpan={months.length + 3}
                                        className="px-3 py-2 text-muted-foreground"
                                    >
                                        No hay egresos registrados en el año.
                                    </td>
                                </tr>
                            )}
                            {expenses.map((line) => (
                                <Fragment key={line.account_id}>
                                    {row(line.account, line, {
                                        data: line.account,
                                    })}
                                </Fragment>
                            ))}
                            {row('Total egresos', expense_total, {
                                strong: true,
                                data: 'expense_total',
                            })}
                            {row('Resultado', result, {
                                strong: true,
                                data: 'result',
                            })}
                            {custody.length > 0 && (
                                <>
                                    {section(
                                        'En custodia (garantías: no son ingreso)',
                                    )}
                                    {custody.map((line) => (
                                        <Fragment key={line.account_id}>
                                            {row(line.account, line, {
                                                data: line.account,
                                            })}
                                        </Fragment>
                                    ))}
                                </>
                            )}
                        </tbody>
                    </table>
                </div>

                <p className="text-xs text-muted-foreground">
                    El mes de un ingreso es el del abono, aunque pague un cargo
                    de otro mes. Lo que un abono deja a cuenta pasa a la cuenta
                    del cargo cuando se aplica.
                </p>
            </div>
        </>
    );
}

IncomeExpenses.layout = (props: { year: number }) => ({
    breadcrumbs: [
        {
            title: `Ingresos y egresos ${props.year}`,
            href: incomeExpenses({ query: { year: props.year } }),
        },
    ],
});
