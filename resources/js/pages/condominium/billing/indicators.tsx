import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, CalendarRange, Scale } from 'lucide-react';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney, formatPercent } from '@/lib/format';
import { indicators } from '@/routes/condominium/billing';
import {
    accountBook,
    aging as agingReport,
    collection,
    incomeExpenses,
} from '@/routes/condominium/billing/reports';
import { summary } from '@/routes/condominium/billing/charges';
import { index as debts } from '@/routes/condominium/billing/debts';
import type { AgingBucket, DebtIndicators, PeriodIndicators } from '@/types';

const MONTHS = [
    'Enero',
    'Febrero',
    'Marzo',
    'Abril',
    'Mayo',
    'Junio',
    'Julio',
    'Agosto',
    'Septiembre',
    'Octubre',
    'Noviembre',
    'Diciembre',
];

type Filters = {
    year: number | null;
    month: number | null;
    account: number | null;
};

function Stat({
    label,
    value,
    hint,
}: {
    label: string;
    value: string;
    hint?: string;
}) {
    return (
        <div className="rounded-lg border p-4">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="text-lg font-semibold tabular-nums">{value}</dd>
            {hint && <dd className="text-xs text-muted-foreground">{hint}</dd>}
        </div>
    );
}

export default function BillingIndicators({
    period,
    debts: debt,
    aging,
    filters,
    years,
    accounts,
    tolerance,
    today,
    can,
}: {
    period: PeriodIndicators;
    debts: DebtIndicators;
    aging: AgingBucket[];
    filters: Filters;
    years: number[];
    accounts: { value: number; label: string }[];
    tolerance: number;
    today: string;
    can: { finance: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const money = (amount: number) => formatMoney(amount, currency);

    const apply = (key: keyof Filters, value: string) => {
        const next = { ...filters, [key]: value === '' ? null : Number(value) };
        router.get(
            indicators({
                query: {
                    year: next.year ?? undefined,
                    month: next.month ?? undefined,
                    account: next.account ?? undefined,
                },
            }).url,
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    const select = (
        key: keyof Filters,
        label: string,
        all: string,
        options: { value: number; label: string }[],
        width: string,
    ) => (
        <NativeSelect
            value={filters[key] ?? ''}
            onChange={(event) => apply(key, event.target.value)}
            className={width}
            aria-label={label}
        >
            <option value="">{all}</option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </NativeSelect>
    );

    const periodName = [
        filters.month ? MONTHS[filters.month - 1] : null,
        filters.year ? String(filters.year) : null,
    ]
        .filter(Boolean)
        .join(' de ');
    const maxAging = Math.max(...aging.map((bucket) => bucket.amount), 0);

    return (
        <>
            <Head title="Indicadores de cobranza" />

            <div className="space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Indicadores de cobranza"
                        description="Los mismos números del resumen de cargos y del estado de deudas, juntos."
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={collection()}>
                                <CalendarRange />
                                Cobranza del mes
                            </Link>
                        </Button>
                        {can.finance && (
                            <>
                                <Button variant="outline" asChild>
                                    <Link href={incomeExpenses()}>
                                        <Scale />
                                        Ingresos y egresos
                                    </Link>
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={accountBook()}>
                                        <BookOpen />
                                        Libro por cuenta
                                    </Link>
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    {select(
                        'year',
                        'Año',
                        'Todos los años',
                        years.map((year) => ({
                            value: year,
                            label: String(year),
                        })),
                        'w-36',
                    )}
                    {select(
                        'month',
                        'Mes',
                        'Todos los meses',
                        MONTHS.map((name, i) => ({
                            value: i + 1,
                            label: name,
                        })),
                        'w-40',
                    )}
                    {select(
                        'account',
                        'Cuenta',
                        'Todas las cuentas',
                        accounts,
                        'w-56',
                    )}
                </div>

                <section className="space-y-3">
                    <div className="flex items-start justify-between gap-4">
                        <Heading
                            variant="small"
                            title={
                                periodName
                                    ? `Cargos de ${periodName}`
                                    : 'Cargos de todos los períodos'
                            }
                            description="Por cobrar, cobrado y recuperación de mora (lo cobrado después del vencimiento). Los cargos anulados no cuentan."
                        />
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={summary({
                                    query: {
                                        year: filters.year ?? undefined,
                                        month: filters.month ?? undefined,
                                        account: filters.account ?? undefined,
                                    },
                                })}
                            >
                                Ver resumen
                            </Link>
                        </Button>
                    </div>
                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        <Stat label="Por cobrar" value={money(period.total)} />
                        <Stat
                            label="Cobrado"
                            value={money(period.collected)}
                            hint={formatPercent(period.collected, period.total)}
                        />
                        <Stat label="Saldo" value={money(period.balance)} />
                        <Stat
                            label="Recuperación de mora"
                            value={money(period.recovered)}
                            hint={`${formatPercent(period.recovered, period.collected)} de lo cobrado`}
                        />
                        <Stat
                            label="Viviendas impagas"
                            value={`${period.units_unpaid} de ${period.units}`}
                            hint="Con algo sin cobrar de estos cargos"
                        />
                    </dl>
                </section>

                <section className="space-y-3">
                    <div className="flex items-start justify-between gap-4">
                        <Heading
                            variant="small"
                            title={`Deuda al ${formatDate(today)}`}
                            description={`De todos los períodos. EN MORA: más de ${tolerance} ${tolerance === 1 ? 'mes' : 'meses'} con algo vencido.`}
                        />
                        <div className="flex flex-wrap justify-end gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={agingReport({
                                        query: {
                                            account:
                                                filters.account ?? undefined,
                                        },
                                    })}
                                >
                                    Antigüedad por vivienda
                                </Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={debts({
                                        query: {
                                            account:
                                                filters.account ?? undefined,
                                        },
                                    })}
                                >
                                    Ver estado de deudas
                                </Link>
                            </Button>
                        </div>
                    </div>
                    <dl className="grid gap-4 sm:grid-cols-3">
                        <Stat
                            label="En mora"
                            value={`${debt.in_arrears} de ${debt.units}`}
                        />
                        <Stat label="Vencido" value={money(debt.overdue)} />
                        <Stat label="Deuda total" value={money(debt.debt)} />
                    </dl>

                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <caption className="sr-only">
                                Antigüedad de la deuda
                            </caption>
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Antigüedad (días desde el vencimiento)
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Viviendas
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Deuda
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        %
                                    </th>
                                    <th className="w-1/3 px-4 py-2">
                                        <span className="sr-only">Gráfico</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {aging.map((bucket) => (
                                    <tr key={bucket.key} className="border-t">
                                        <td className="px-4 py-2">
                                            {bucket.label}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            {bucket.units}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            {money(bucket.amount)}
                                        </td>
                                        <td className="px-4 py-2 text-right text-muted-foreground tabular-nums">
                                            {formatPercent(
                                                bucket.amount,
                                                debt.debt,
                                            )}
                                        </td>
                                        <td className="px-4 py-2">
                                            <div
                                                className="h-2 rounded-full bg-primary"
                                                style={{
                                                    width: `${maxAging > 0 ? (bucket.amount / maxAging) * 100 : 0}%`,
                                                }}
                                                aria-hidden
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="border-t font-medium">
                                    <td className="px-4 py-2">Total</td>
                                    <td />
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        {money(debt.debt)}
                                    </td>
                                    <td colSpan={2} />
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>
            </div>
        </>
    );
}

BillingIndicators.layout = {
    breadcrumbs: [{ title: 'Indicadores', href: indicators() }],
};
