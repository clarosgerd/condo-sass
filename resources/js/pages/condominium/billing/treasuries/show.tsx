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
import { index, show } from '@/routes/condominium/billing/treasuries';
import { index as statements } from '@/routes/condominium/billing/treasuries/statements';

type Row = {
    date: string;
    kind: 'payment' | 'refund' | 'expense' | 'transfer';
    id: number;
    label: string;
    detail: string | null;
    in: number;
    out: number;
    balance: number;
};

/** CJ1 (CAJ-04): los movimientos de una caja en un rango, con el saldo después de cada uno. */
export default function TreasuryShow({
    treasury,
    filters,
    opening,
    closing,
    rows,
}: {
    treasury: {
        id: number;
        name: string;
        kind: 'cash' | 'bank';
        kind_label: string;
        collection: boolean;
        is_active: boolean;
        opening_balance: number;
        opening_on: string | null;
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
            show(treasury.id, { query: { ...filters, ...changes } }).url,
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
            <Head title={treasury.name} />

            <div className="max-w-5xl space-y-6 p-4">
                <div className="space-y-4">
                    <Heading
                        title={treasury.name}
                        description={`${treasury.kind_label}${treasury.collection ? ' · la cuenta que ven los residentes para pagar' : ''}${treasury.opening_on ? ` · saldo inicial ${money(treasury.opening_balance)} al ${formatDate(treasury.opening_on)}` : ' · sin saldo inicial cargado'}`}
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
                            type="billing.treasury-movements"
                            filters={{ ...filters, treasury: treasury.id }}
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

                <div className="flex flex-wrap gap-3">
                    <Button variant="outline" asChild>
                        <Link href={index()}>Volver a las cajas</Link>
                    </Button>
                    {treasury.kind === 'bank' && (
                        <Button variant="outline" asChild>
                            <Link
                                href={statements(treasury.id)}
                                data-statements
                            >
                                Extractos del banco
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
        </>
    );
}

TreasuryShow.layout = (props: { treasury: { id: number; name: string } }) => ({
    breadcrumbs: [
        { title: 'Cajas', href: index() },
        { title: props.treasury.name, href: show(props.treasury.id) },
    ],
});
