import { Head, Link, useForm } from '@inertiajs/react';
import { ChartColumn } from 'lucide-react';
import type { FormEvent } from 'react';
import { DebtReminderButton } from '@/components/billing/debt-reminder-button';
import { PaymentsTabs } from '@/components/billing/payments-tabs';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { cn } from '@/lib/utils';
import {
    index,
    tolerance as toleranceRoute,
} from '@/routes/condominium/billing/debts';
import { indicators } from '@/routes/condominium/billing';
import { create as registerPayment } from '@/routes/condominium/billing/payments';
import { show as statement } from '@/routes/condominium/billing/statements';
import type { DebtRow, Paginated } from '@/types';

type NumberOption = { value: number; label: string };

/**
 * BIL-11: el color crece con los meses en mora (amarillo, naranja, rojo); nunca verde para mora.
 */
function severityClass(months: number): string {
    if (months >= 3) {
        return 'bg-red-600 text-white';
    }

    return months === 2
        ? 'bg-orange-500 text-white'
        : 'bg-yellow-300 text-yellow-950';
}

export default function DebtsIndex({
    rows,
    filters,
    accounts,
    totals,
    tolerance,
    max_tolerance,
    today,
    pending_requests,
    can,
}: {
    rows: Paginated<DebtRow>;
    filters: ListingFilters & {
        account: number | null;
        status: 'in_arrears' | 'current' | null;
        months: number | null;
    };
    accounts: NumberOption[];
    totals: {
        units: number;
        in_arrears: number;
        debt: number;
        overdue: number;
    };
    tolerance: number;
    max_tolerance: number;
    today: string;
    pending_requests: number;
    can: { manage_bank: boolean; update_tolerance: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<DebtRow>[] = [
        {
            key: 'code',
            label: 'Unidad',
            sortable: true,
            render: (row) => (
                <Link
                    href={statement(row.unit_id)}
                    className="font-medium hover:underline"
                    title="Ver estado de cuenta"
                >
                    {row.code}
                </Link>
            ),
        },
        {
            key: 'contact',
            label: 'Responsable de pago',
            render: (row) => row.contact ?? '—',
        },
        {
            key: 'months',
            label: 'Meses en mora',
            sortable: true,
            render: (row) =>
                row.months === 0 ? (
                    <span className="text-muted-foreground">—</span>
                ) : (
                    <span
                        className={cn(
                            'inline-flex min-w-8 justify-center rounded-full px-2 py-0.5 text-xs font-semibold',
                            severityClass(row.months),
                        )}
                        title={
                            row.oldest_period
                                ? `Vencido desde ${monthLabel(row.oldest_period)}`
                                : undefined
                        }
                    >
                        {row.months}
                    </span>
                ),
        },
        {
            key: 'overdue',
            label: 'Vencido',
            align: 'right',
            render: (row) =>
                row.overdue > 0 ? formatMoney(row.overdue, currency) : '—',
        },
        {
            key: 'debt',
            label: 'Deuda total',
            sortable: true,
            align: 'right',
            render: (row) => formatMoney(row.debt, currency),
        },
        {
            key: 'status',
            label: 'Estado',
            render: (row) => (
                <Badge variant={row.in_arrears ? 'destructive' : 'outline'}>
                    {row.in_arrears ? 'EN MORA' : 'VIGENTE'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            label: '',
            align: 'right',
            render: (row) =>
                row.debt > 0 && (
                    <div className="flex items-start justify-end gap-3">
                        {row.reminder && (
                            <DebtReminderButton
                                unitId={row.unit_id}
                                reminder={row.reminder}
                            />
                        )}
                        <Link
                            href={registerPayment({
                                query: { unidad: row.unit_id },
                            })}
                            className="py-1.5 text-sm hover:underline"
                        >
                            Registrar abono
                        </Link>
                    </div>
                ),
        },
    ];

    const filtered =
        filters.account !== null ||
        filters.status !== null ||
        filters.months !== null;

    return (
        <>
            <Head title="Estado de deudas" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Abonos"
                        description={`La deuda de cada unidad al ${formatDate(today)}. Meses en mora: períodos con algo vencido. Con más de ${tolerance} ${tolerance === 1 ? 'mes' : 'meses'} vencidos, la unidad está EN MORA.`}
                    />
                    <Button variant="outline" asChild>
                        <Link
                            href={indicators({
                                query: {
                                    account: filters.account ?? undefined,
                                },
                            })}
                        >
                            <ChartColumn />
                            Ver indicadores
                        </Link>
                    </Button>
                </div>

                <PaymentsTabs
                    active="debts"
                    pending={pending_requests}
                    canManageBank={can.manage_bank}
                />

                <dl className="grid gap-4 text-sm sm:grid-cols-4">
                    <div className="rounded-lg border p-4">
                        <dt className="text-muted-foreground">En mora</dt>
                        <dd className="text-lg font-semibold">
                            {totals.in_arrears} de {totals.units}
                        </dd>
                    </div>
                    <div className="rounded-lg border p-4">
                        <dt className="text-muted-foreground">Vencido</dt>
                        <dd className="text-lg font-semibold">
                            {formatMoney(totals.overdue, currency)}
                        </dd>
                    </div>
                    <div className="rounded-lg border p-4">
                        <dt className="text-muted-foreground">Deuda total</dt>
                        <dd className="text-lg font-semibold">
                            {formatMoney(totals.debt, currency)}
                        </dd>
                    </div>
                    <div className="rounded-lg border p-4">
                        <dt className="text-muted-foreground">
                            Tolerancia de mora
                        </dt>
                        <dd>
                            {can.update_tolerance ? (
                                <ToleranceForm
                                    tolerance={tolerance}
                                    max={max_tolerance}
                                />
                            ) : (
                                <span className="text-lg font-semibold">
                                    {tolerance}{' '}
                                    {tolerance === 1 ? 'mes' : 'meses'}
                                </span>
                            )}
                        </dd>
                    </div>
                </dl>

                <DataTable
                    exportType="billing.debts"
                    url={url}
                    rows={rows}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.unit_id}
                    searchPlaceholder="Buscar por unidad o responsable"
                    emptyMessage="Todavía no hay unidades que reciban cargos."
                    filteredMessage="Ninguna unidad coincide con el filtro."
                    filtered={filtered}
                    toolbar={
                        <div className="flex flex-wrap gap-2">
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
                            <NativeSelect
                                value={filters.status ?? ''}
                                onChange={(event) =>
                                    apply({ status: event.target.value })
                                }
                                className="w-40"
                                aria-label="Estado"
                            >
                                <option value="">Todos los estados</option>
                                <option value="in_arrears">En mora</option>
                                <option value="current">Vigentes</option>
                            </NativeSelect>
                            <NativeSelect
                                value={filters.months ?? ''}
                                onChange={(event) =>
                                    apply({ months: event.target.value })
                                }
                                className="w-44"
                                aria-label="Meses en mora"
                            >
                                <option value="">Todos los meses</option>
                                <option value="0">Sin mora</option>
                                <option value="1">1 mes</option>
                                <option value="2">2 meses</option>
                                <option value="3">3 meses o más</option>
                            </NativeSelect>
                        </div>
                    }
                />
            </div>
        </>
    );
}

function ToleranceForm({ tolerance, max }: { tolerance: number; max: number }) {
    const form = useForm({ delinquency_tolerance_months: String(tolerance) });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(toleranceRoute().url, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="flex items-center gap-2">
            <NativeSelect
                value={form.data.delinquency_tolerance_months}
                onChange={(event) =>
                    form.setData(
                        'delinquency_tolerance_months',
                        event.target.value,
                    )
                }
                className="w-28"
                aria-label="Tolerancia de mora"
            >
                {Array.from({ length: max + 1 }, (_, months) => (
                    <option key={months} value={months}>
                        {months} {months === 1 ? 'mes' : 'meses'}
                    </option>
                ))}
            </NativeSelect>
            <Button
                type="submit"
                size="sm"
                variant="outline"
                disabled={
                    form.processing ||
                    form.data.delinquency_tolerance_months === String(tolerance)
                }
            >
                Guardar
            </Button>
        </form>
    );
}

DebtsIndex.layout = {
    breadcrumbs: [{ title: 'Abonos', href: index() }],
};
