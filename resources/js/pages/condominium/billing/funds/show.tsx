import { Head, Link, router } from '@inertiajs/react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import type { RangeFilters } from '@/components/reports/date-range';
import { DateRange, ReportTable } from '@/components/reports/date-range';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show as expenseShow } from '@/routes/condominium/billing/expenses';
import { show as paymentShow } from '@/routes/condominium/billing/payments';
import { index, show } from '@/routes/condominium/billing/funds';

type Row = {
    date: string;
    kind: 'payment' | 'expense' | 'transfer';
    id: number;
    label: string;
    detail: string | null;
    in: number;
    out: number;
    balance: number;
};

/** FO1 (FON-05): los movimientos de un fondo en un rango, con el saldo después de cada uno. */
export default function FundShow({
    fund,
    filters,
    opening,
    closing,
    rows,
}: {
    fund: {
        id: number;
        name: string;
        description: string | null;
        target: number | null;
        is_active: boolean;
        opening_balance: number;
        starts_on: string;
    };
    filters: RangeFilters;
    opening: number;
    closing: number;
    rows: Row[];
}) {
    const { tenant } = useTenant();
    const money = (amount: number) => formatMoney(amount, tenant?.currency);
    const go = (changes: Partial<RangeFilters>) =>
        router.get(
            show(fund.id, { query: { ...filters, ...changes } }).url,
            {},
            { preserveScroll: true },
        );
    const label = (row: Row) =>
        row.kind === 'payment' ? (
            <Link href={paymentShow(row.id)} className="hover:underline">
                {row.label}
            </Link>
        ) : row.kind === 'expense' ? (
            <Link href={expenseShow(row.id)} className="hover:underline">
                {row.label}
            </Link>
        ) : (
            row.label
        );

    return (
        <>
            <Head title={fund.name} />

            <div className="max-w-5xl space-y-6 p-4">
                <div className="space-y-4">
                    <Heading
                        title={fund.name}
                        description={`${fund.description ? `${fund.description} · ` : ''}arranca el ${formatDate(fund.starts_on)} con ${money(fund.opening_balance)}${fund.target ? ` · meta ${money(fund.target)}` : ''}${fund.is_active ? '' : ' · desactivado'}`}
                    />
                    <DateRange filters={filters} onChange={go}>
                        <p className="pb-2 text-sm" data-closing>
                            Saldo al terminar:{' '}
                            <span
                                className={cn(
                                    'font-medium',
                                    closing < 0 && 'text-destructive',
                                )}
                            >
                                {money(closing)}
                            </span>
                        </p>
                    </DateRange>
                </div>

                <ReportTable<Row>
                    title="Movimientos"
                    action={
                        <ExportMenu
                            type="billing.fund-movements"
                            filters={{ ...filters, fund: fund.id }}
                        />
                    }
                    columns={[
                        {
                            label: 'Fecha',
                            value: (row) => formatDate(row.date),
                        },
                        { label: 'Movimiento', value: label },
                        {
                            label: 'Detalle',
                            value: (row) => (
                                <span className="text-muted-foreground">
                                    {row.detail ?? '—'}
                                </span>
                            ),
                        },
                        {
                            label: 'Entra',
                            align: 'right',
                            value: (row) => (row.in ? money(row.in) : ''),
                        },
                        {
                            label: 'Sale',
                            align: 'right',
                            value: (row) => (row.out ? money(row.out) : ''),
                        },
                        {
                            label: 'Saldo',
                            align: 'right',
                            value: (row) => (
                                <span
                                    className={cn(
                                        row.balance < 0 && 'text-destructive',
                                    )}
                                >
                                    {money(row.balance)}
                                </span>
                            ),
                        },
                    ]}
                    rows={rows}
                    rowKey={(row) => `${row.kind}-${row.id}`}
                    empty="Sin movimientos en el rango."
                />
                <p className="text-sm text-muted-foreground" data-opening>
                    Saldo al empezar el rango: {money(opening)}.
                </p>

                <Button variant="outline" asChild>
                    <Link href={index()}>Volver a los fondos</Link>
                </Button>
            </div>
        </>
    );
}

FundShow.layout = (props: { fund: { id: number; name: string } }) => ({
    breadcrumbs: [
        { title: 'Fondos', href: index() },
        { title: props.fund.name, href: show(props.fund.id) },
    ],
});
