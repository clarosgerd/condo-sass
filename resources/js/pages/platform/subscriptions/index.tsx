import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatNumber } from '@/lib/format';
import { generate, index, show } from '@/routes/platform/subscriptions';
import type { OrganizationStatus } from '@/types';

type Row = {
    id: number;
    name: string;
    status: OrganizationStatus;
    plan: string | null;
    monthly_price: string | null;
    units: number;
    last_period: string | null;
    reviews: number;
    billed: string;
    paid: string;
    balance: string;
    balance_minor: number;
    overdue: string;
    overdue_since: string | null;
};

export default function SubscriptionsIndex({
    organizations,
    filters,
    totals,
    current_period,
}: {
    organizations: Row[];
    filters: { owing: boolean };
    totals: {
        balance: string;
        overdue: string;
        owing: number;
        collected_this_month: string;
    };
    current_period: string;
}) {
    const form = useForm({ period: current_period });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (
            confirm(
                `¿Generar los cobros de ${form.data.period} para las administradoras activas con precio en su plan?`,
            )
        ) {
            form.post(generate().url, { preserveScroll: true });
        }
    };

    const stats = [
        { label: 'Por cobrar', value: totals.balance },
        { label: 'Vencido', value: totals.overdue },
        {
            label: 'Administradoras con deuda',
            value: formatNumber(totals.owing),
        },
        { label: 'Cobrado este mes', value: totals.collected_this_month },
    ];

    return (
        <>
            <Head title="Facturación" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Facturación"
                    description="Lo que cada administradora le debe a la plataforma. Los cobros y los pagos se registran a mano."
                />

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {stats.map((stat) => (
                        <div key={stat.label} className="rounded-xl border p-4">
                            <div className="text-sm text-muted-foreground">
                                {stat.label}
                            </div>
                            <div className="mt-1 text-xl font-semibold">
                                {stat.value}
                            </div>
                        </div>
                    ))}
                </div>

                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="owing"
                            checked={filters.owing}
                            onCheckedChange={(checked) =>
                                router.get(
                                    index.url({
                                        query:
                                            checked === true
                                                ? { owing: 1 }
                                                : {},
                                    }),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        />
                        <Label htmlFor="owing">Solo las que deben</Label>
                    </div>

                    <form onSubmit={submit} className="flex items-end gap-2">
                        <div className="grid gap-1">
                            <Label htmlFor="period" className="text-xs">
                                Mes a cobrar
                            </Label>
                            <Input
                                id="period"
                                type="month"
                                value={form.data.period}
                                onChange={(event) =>
                                    form.setData('period', event.target.value)
                                }
                                required
                                className="w-44"
                            />
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            Generar cobros del mes
                        </Button>
                    </form>
                </div>

                {organizations.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {filters.owing
                            ? 'Ninguna administradora debe.'
                            : 'Todavía no hay administradoras.'}
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Administradora
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Plan
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Viviendas
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Último cobro
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Saldo
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Vencido
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Estado
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {organizations.map((row) => (
                                    <tr key={row.id}>
                                        <td className="px-4 py-2">
                                            <Link
                                                href={show(row.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {row.name}
                                            </Link>
                                            {row.reviews > 0 && (
                                                <span className="block text-xs text-destructive">
                                                    {row.reviews === 1
                                                        ? '1 pago por QR por revisar'
                                                        : `${row.reviews} pagos por QR por revisar`}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-2">
                                            {row.plan ?? 'Sin plan'}
                                            {row.monthly_price && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {row.monthly_price}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {formatNumber(row.units)}
                                        </td>
                                        <td className="px-4 py-2">
                                            {row.last_period ?? '—'}
                                        </td>
                                        <td
                                            className={`px-4 py-2 text-right font-medium ${row.balance_minor > 0 ? '' : 'text-muted-foreground'}`}
                                        >
                                            {row.balance_minor < 0
                                                ? `${row.balance.replace('-', '')} a favor`
                                                : row.balance}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {row.overdue_since ? (
                                                <span className="text-destructive">
                                                    {row.overdue}
                                                    <span className="block text-xs">
                                                        desde el{' '}
                                                        {formatDate(
                                                            row.overdue_since,
                                                        )}
                                                    </span>
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-2">
                                            <OrganizationStatusBadge
                                                status={row.status}
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

SubscriptionsIndex.layout = {
    breadcrumbs: [{ title: 'Facturación', href: index() }],
};
