import { Head, Link } from '@inertiajs/react';
import { ChartPie, Plus, Repeat, Upload } from 'lucide-react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import {
    create,
    importMethod as importExpenses,
    index,
    show,
} from '@/routes/condominium/billing/expenses';
import { index as fixedExpenses } from '@/routes/condominium/billing/fixed-expenses';
import { expenses as expensesReport } from '@/routes/condominium/billing/reports';
import type { ExpenseRow, Paginated } from '@/types';

type NumberOption = { value: number; label: string };
type Option = { value: string; label: string };

export default function ExpensesIndex({
    expenses,
    totals,
    filters,
    accounts,
    suppliers,
    methods,
    can,
}: {
    expenses: Paginated<ExpenseRow>;
    totals: { count: number; amount: number };
    filters: ListingFilters & {
        account: number | null;
        supplier: number | null;
        method: string | null;
        status: 'active' | 'void' | 'all';
        from: string | null;
        to: string | null;
    };
    accounts: NumberOption[];
    suppliers: NumberOption[];
    methods: Option[];
    can: { create: boolean; import: boolean; fixed: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<ExpenseRow>[] = [
        {
            key: 'number',
            label: 'Número',
            sortable: true,
            render: (row) => (
                <Link
                    href={show(row.id)}
                    className="font-medium hover:underline"
                >
                    {row.number}
                </Link>
            ),
        },
        {
            key: 'spent_on',
            label: 'Fecha',
            sortable: true,
            render: (row) => formatDate(row.spent_on),
        },
        {
            key: 'detail',
            label: 'Detalle',
            render: (row) => (
                <div>
                    <div className={row.void ? 'line-through' : undefined}>
                        {row.description}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.account}
                        {row.supplier ? ` · ${row.supplier}` : ''}
                    </div>
                </div>
            ),
        },
        {
            key: 'method',
            label: 'Forma de pago',
            render: (row) => row.method_label,
        },
        {
            key: 'amount',
            label: 'Monto',
            sortable: true,
            align: 'right',
            className: 'whitespace-nowrap tabular-nums',
            render: (row) => (
                <span
                    className={
                        row.void ? 'text-muted-foreground line-through' : ''
                    }
                >
                    {formatMoney(row.amount, currency)}
                </span>
            ),
        },
        {
            key: 'status',
            label: '',
            render: (row) =>
                row.void && <Badge variant="outline">Anulado</Badge>,
        },
    ];

    return (
        <>
            <Head title="Egresos" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Egresos"
                        description="Los gastos del condominio: servicios, mantenimiento, sueldos. No se editan: un error se corrige anulando y cargando de nuevo."
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={expensesReport()}>
                                <ChartPie />
                                Gastos por proveedor
                            </Link>
                        </Button>
                        {can.fixed && (
                            <Button variant="outline" asChild>
                                <Link href={fixedExpenses()}>
                                    <Repeat />
                                    Gastos fijos
                                </Link>
                            </Button>
                        )}
                        {can.import && (
                            <Button variant="outline" asChild>
                                <Link href={importExpenses()}>
                                    <Upload />
                                    Importar
                                </Link>
                            </Button>
                        )}
                        {can.create && (
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus />
                                    Registrar egreso
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <dl className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-lg border p-4">
                        <dt className="text-muted-foreground">
                            {filters.status === 'void'
                                ? 'Anulados'
                                : 'Total registrado'}
                        </dt>
                        <dd
                            className="text-lg font-semibold tabular-nums"
                            data-expenses-total
                        >
                            {filters.status === 'void'
                                ? '—'
                                : formatMoney(totals.amount, currency)}
                        </dd>
                    </div>
                    <div className="rounded-lg border p-4">
                        <dt className="text-muted-foreground">Egresos</dt>
                        <dd className="text-lg font-semibold">
                            {filters.status === 'void'
                                ? expenses.total
                                : totals.count}
                        </dd>
                    </div>
                </dl>

                <DataTable
                    exportType="billing.expenses"
                    url={url}
                    rows={expenses}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.id}
                    searchPlaceholder="Buscar por detalle, referencia o factura"
                    emptyMessage="Todavía no hay egresos registrados."
                    filteredMessage="Ningún egreso coincide con el filtro."
                    filtered={
                        filters.account !== null ||
                        filters.supplier !== null ||
                        filters.method !== null ||
                        filters.status !== 'active' ||
                        filters.from !== null ||
                        filters.to !== null
                    }
                    toolbar={
                        <div className="flex flex-wrap gap-2">
                            <Input
                                type="date"
                                value={filters.from ?? ''}
                                onChange={(event) =>
                                    apply({ from: event.target.value })
                                }
                                className="w-40"
                                aria-label="Desde"
                            />
                            <Input
                                type="date"
                                value={filters.to ?? ''}
                                onChange={(event) =>
                                    apply({ to: event.target.value })
                                }
                                className="w-40"
                                aria-label="Hasta"
                            />
                            <NativeSelect
                                value={filters.account ?? ''}
                                onChange={(event) =>
                                    apply({ account: event.target.value })
                                }
                                className="w-52"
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
                            <NativeSelect
                                value={filters.supplier ?? ''}
                                onChange={(event) =>
                                    apply({ supplier: event.target.value })
                                }
                                className="w-48"
                                aria-label="Proveedor"
                            >
                                <option value="">Todos los proveedores</option>
                                {suppliers.map((supplier) => (
                                    <option
                                        key={supplier.value}
                                        value={supplier.value}
                                    >
                                        {supplier.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <NativeSelect
                                value={filters.method ?? ''}
                                onChange={(event) =>
                                    apply({ method: event.target.value })
                                }
                                className="w-40"
                                aria-label="Forma de pago"
                            >
                                <option value="">Toda forma de pago</option>
                                {methods.map((method) => (
                                    <option
                                        key={method.value}
                                        value={method.value}
                                    >
                                        {method.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <NativeSelect
                                value={filters.status}
                                onChange={(event) =>
                                    apply({ status: event.target.value })
                                }
                                className="w-44"
                                aria-label="Estado"
                            >
                                <option value="active">Registrados</option>
                                <option value="void">Anulados</option>
                                <option value="all">Todos</option>
                            </NativeSelect>
                        </div>
                    }
                />
            </div>
        </>
    );
}

ExpensesIndex.layout = {
    breadcrumbs: [{ title: 'Egresos', href: index() }],
};
