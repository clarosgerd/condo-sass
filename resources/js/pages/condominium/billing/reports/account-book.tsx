import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { show as showExpense } from '@/routes/condominium/billing/expenses';
import { show as showPayment } from '@/routes/condominium/billing/payments';
import { accountBook } from '@/routes/condominium/billing/reports';
import type { Paginated } from '@/types';

type BookRow = {
    key: string;
    account_id: number;
    account: string;
    date: string;
    kind: 'payment' | 'expense';
    kind_label: string;
    document: string;
    party: string | null;
    detail: string;
    income: number;
    expense: number;
    link: { type: 'payment' | 'expense'; id: number };
};

type Option = { value: number; label: string };

export default function AccountBook({
    rows,
    totals,
    filters,
    accounts,
}: {
    rows: Paginated<BookRow>;
    totals: { income: number; expense: number; count: number };
    filters: ListingFilters & {
        from: string;
        to: string;
        account: number | null;
    };
    accounts: Option[];
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const money = (amount: number) =>
        amount === 0 ? '' : formatMoney(amount, currency);
    const url = accountBook().url;
    const apply = useListing(url, filters);

    const columns: Column<BookRow>[] = [
        {
            key: 'account',
            label: 'Cuenta',
            render: (row) => (
                <span className="whitespace-nowrap">{row.account}</span>
            ),
        },
        {
            key: 'date',
            label: 'Fecha',
            render: (row) => (
                <span className="whitespace-nowrap">
                    {formatDate(row.date)}
                </span>
            ),
        },
        {
            key: 'document',
            label: 'Comprobante',
            render: (row) => (
                <Link
                    href={
                        row.link.type === 'payment'
                            ? showPayment(row.link.id)
                            : showExpense(row.link.id)
                    }
                    className="whitespace-nowrap hover:underline"
                >
                    {row.document}
                </Link>
            ),
        },
        {
            key: 'party',
            label: 'Vivienda o proveedor',
            render: (row) => row.party ?? '—',
        },
        { key: 'detail', label: 'Detalle', render: (row) => row.detail },
        {
            key: 'income',
            label: 'Ingreso',
            align: 'right',
            render: (row) => (
                <span className="whitespace-nowrap">{money(row.income)}</span>
            ),
        },
        {
            key: 'expense',
            label: 'Egreso',
            align: 'right',
            render: (row) => (
                <span className="whitespace-nowrap">{money(row.expense)}</span>
            ),
        },
    ];

    return (
        <>
            <Head title="Libro por cuenta" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Libro por cuenta"
                    description="Para el contador: cada cobro aplicado a un cargo de la cuenta (con la fecha y el recibo del abono) y cada egreso registrado. Lo cobrado a cuenta y los reintegros están en Ingresos y egresos."
                />

                <dl className="grid gap-4 text-sm sm:grid-cols-3">
                    <div className="rounded-lg border p-4" data-total="income">
                        <dt className="text-muted-foreground">Ingresos</dt>
                        <dd className="text-xl font-semibold whitespace-nowrap">
                            {formatMoney(totals.income, currency)}
                        </dd>
                    </div>
                    <div className="rounded-lg border p-4" data-total="expense">
                        <dt className="text-muted-foreground">Egresos</dt>
                        <dd className="text-xl font-semibold whitespace-nowrap">
                            {formatMoney(totals.expense, currency)}
                        </dd>
                    </div>
                    <div className="rounded-lg border p-4">
                        <dt className="text-muted-foreground">Movimientos</dt>
                        <dd className="text-xl font-semibold">
                            {totals.count}
                        </dd>
                    </div>
                </dl>

                <DataTable
                    exportType="billing.account-book"
                    url={url}
                    rows={rows}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.key}
                    searchPlaceholder="Buscar por comprobante, vivienda, proveedor o detalle"
                    emptyMessage="No hay movimientos en el rango."
                    filteredMessage="Ningún movimiento coincide con el filtro."
                    filtered={filters.account !== null}
                    toolbar={
                        <>
                            <NativeSelect
                                value={filters.account ?? ''}
                                onChange={(event) =>
                                    apply({ account: event.target.value })
                                }
                                className="w-56"
                                aria-label="Cuenta"
                            >
                                <option value="">Todas las cuentas</option>
                                {accounts.map((account) => (
                                    <option
                                        key={account.value}
                                        value={account.value}
                                    >
                                        {account.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <Input
                                type="date"
                                value={filters.from}
                                onChange={(event) =>
                                    event.target.value &&
                                    apply({ from: event.target.value })
                                }
                                className="w-40"
                                aria-label="Desde"
                            />
                            <Input
                                type="date"
                                value={filters.to}
                                onChange={(event) =>
                                    event.target.value &&
                                    apply({ to: event.target.value })
                                }
                                className="w-40"
                                aria-label="Hasta"
                            />
                        </>
                    }
                />
            </div>
        </>
    );
}

AccountBook.layout = {
    breadcrumbs: [{ title: 'Libro por cuenta', href: accountBook() }],
};
