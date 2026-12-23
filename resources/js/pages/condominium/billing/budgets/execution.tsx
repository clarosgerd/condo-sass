import { Head, Link, router } from '@inertiajs/react';
import { BudgetComparison } from '@/components/billing/budget-comparison';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import type { BudgetExecution } from '@/lib/budgets';
import { formatMoney, formatMonthYear } from '@/lib/format';
import { cn } from '@/lib/utils';
import {
    execution as executionRoute,
    index,
    show,
} from '@/routes/condominium/billing/budgets';

const pad = (month: number) => String(month).padStart(2, '0');

/** PR2 (PRE-03): la ejecución del presupuesto aprobado, del mes elegido y del acumulado. */
export default function BudgetExecutionPage({
    year,
    month,
    execution,
    years,
}: {
    year: number;
    month: number;
    execution: BudgetExecution | null;
    years: number[];
}) {
    const { tenant } = useTenant();
    const money = (amount: number) => formatMoney(amount, tenant?.currency);
    const go = (nextYear: number, nextMonth: number | null) =>
        router.get(
            executionRoute(nextYear, {
                query: nextMonth === null ? {} : { month: nextMonth },
            }).url,
            {},
            { preserveScroll: true },
        );

    return (
        <>
            <Head title={`Ejecución del presupuesto ${year}`} />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={`Ejecución del presupuesto ${year}`}
                        description="Lo presupuestado contra lo real, por caja: los ingresos por lo cobrado y los egresos por lo pagado."
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <NativeSelect
                            aria-label="Año"
                            className="w-28"
                            value={year}
                            onChange={(event) =>
                                go(Number(event.target.value), null)
                            }
                        >
                            {years.map((option) => (
                                <option key={option} value={option}>
                                    {option}
                                </option>
                            ))}
                        </NativeSelect>
                        <NativeSelect
                            id="month"
                            aria-label="Mes"
                            className="w-44"
                            value={month}
                            onChange={(event) =>
                                go(year, Number(event.target.value))
                            }
                        >
                            {Array.from({ length: 12 }, (_, i) => i + 1).map(
                                (option) => (
                                    <option key={option} value={option}>
                                        Hasta{' '}
                                        {formatMonthYear(
                                            `${year}-${pad(option)}-01`,
                                        ).replace(` de ${year}`, '')}
                                    </option>
                                ),
                            )}
                        </NativeSelect>
                        <ExportMenu
                            type="billing.budget-execution"
                            filters={{ year, month }}
                        />
                    </div>
                </div>

                {execution && (
                    <>
                        <dl className="grid gap-4 text-sm sm:grid-cols-3">
                            {(
                                [
                                    [
                                        'Ingresos',
                                        execution.income_total,
                                        'income',
                                    ],
                                    [
                                        'Egresos',
                                        execution.expense_total,
                                        'expense',
                                    ],
                                    ['Resultado', execution.result, 'result'],
                                ] as const
                            ).map(([label, line, key]) => {
                                const bad =
                                    key === 'expense'
                                        ? line.difference > 0
                                        : line.difference < 0;

                                return (
                                    <div
                                        key={key}
                                        className="rounded-lg border p-4"
                                        data-summary={key}
                                    >
                                        <dt className="text-muted-foreground">
                                            {label} en lo que va del año
                                        </dt>
                                        <dd className="mt-1 text-xl font-semibold">
                                            {money(line.ytd_actual)}
                                        </dd>
                                        <dd
                                            className={cn(
                                                'text-xs',
                                                bad
                                                    ? 'text-destructive'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            Presupuestado{' '}
                                            {money(line.ytd_budget)}
                                            {line.percent !== null &&
                                                ` · ${line.percent} %`}
                                        </dd>
                                    </div>
                                );
                            })}
                        </dl>

                        <BudgetComparison
                            execution={execution}
                            currency={tenant?.currency}
                            full
                        />

                        <p className="text-xs text-muted-foreground">
                            Versión {execution.version} del presupuesto. El
                            acumulado va de enero al mes elegido. Diferencia =
                            real − presupuestado: en rojo, un ingreso por debajo
                            o un egreso por encima de lo previsto.
                        </p>
                    </>
                )}

                <Button variant="outline" asChild>
                    <Link href={show(year)}>Ver el presupuesto</Link>
                </Button>
            </div>
        </>
    );
}

BudgetExecutionPage.layout = (props: { year: number }) => ({
    breadcrumbs: [
        { title: 'Presupuesto', href: index() },
        { title: String(props.year), href: show(props.year) },
        { title: 'Ejecución', href: executionRoute(props.year) },
    ],
});
