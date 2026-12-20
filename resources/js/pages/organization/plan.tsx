import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import { index, pay, show } from '@/routes/organization';
import { show as intentShow } from '@/routes/organization/payments';
import type { OrganizationStatus } from '@/types';

type Charge = {
    id: number;
    period: string;
    plan: string | null;
    units: number;
    amount: string;
    pending: string;
    due_date: string;
    status: 'paid' | 'partial' | 'pending' | 'overdue';
};

type Payment = {
    id: number;
    paid_on: string;
    amount: string;
    method: string;
    reference: string | null;
};

const STATUS: Record<
    Charge['status'],
    { label: string; variant: 'secondary' | 'outline' | 'destructive' }
> = {
    paid: { label: 'Pagado', variant: 'secondary' },
    partial: { label: 'Pago parcial', variant: 'outline' },
    pending: { label: 'Por vencer', variant: 'outline' },
    overdue: { label: 'Vencido', variant: 'destructive' },
};

/** X1 y X2: el plan de la administradora, lo que debe y el pago por QR. */
export default function OrganizationPlan({
    organization,
    organizations,
    account,
    can_pay,
    intents,
    charges,
    payments,
}: {
    organization: {
        id: number;
        name: string;
        status: OrganizationStatus;
        plan: string | null;
        monthly_price: string | null;
        units: number;
        max_units: number | null;
    };
    organizations: { value: number; label: string }[];
    account: {
        balance: string;
        balance_minor: number;
        overdue: string;
        overdue_since: string | null;
    };
    can_pay: boolean;
    intents: { id: number; amount: number; status_label: string }[];
    charges: Charge[];
    payments: Payment[];
}) {
    const [busy, setBusy] = useState(false);
    const error = usePage().props.errors.payment;
    const exceeded =
        organization.max_units !== null &&
        organization.units > organization.max_units;

    return (
        <>
            <Head title="Plan y pagos" />

            <div className="max-w-4xl space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={organization.name}
                        description="Tu plan y lo que pagás por usar el sistema."
                    />
                    {organizations.length > 1 && (
                        <NativeSelect
                            aria-label="Administradora"
                            className="w-64"
                            value={organization.id}
                            onChange={(event) =>
                                router.get(show(Number(event.target.value)).url)
                            }
                        >
                            {organizations.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </div>

                {organization.status === 'suspended' && (
                    <div className="space-y-2 rounded-lg border border-destructive p-4 text-sm">
                        <OrganizationStatusBadge status={organization.status} />
                        <p>
                            La administradora está suspendida y nadie puede
                            entrar a sus condominios. Cuando te pongas al día,
                            te la reactivamos.
                        </p>
                    </div>
                )}

                {error && <AlertError errors={[error]} />}

                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="rounded-xl border p-4">
                        <div className="text-sm text-muted-foreground">
                            Plan
                        </div>
                        <div className="mt-1 text-xl font-semibold">
                            {organization.plan ?? 'Sin plan'}
                        </div>
                        <p className="mt-1 text-sm">
                            {organization.monthly_price &&
                                `${organization.monthly_price} por mes · `}
                            {formatNumber(organization.units)}
                            {organization.max_units === null
                                ? ' viviendas'
                                : ` de ${formatNumber(organization.max_units)} viviendas`}
                        </p>
                        {exceeded && (
                            <p className="mt-1 text-sm font-medium text-destructive">
                                Superaste el tope de tu plan.
                            </p>
                        )}
                    </div>
                    <div className="space-y-3 rounded-xl border p-4">
                        <div>
                            <div className="text-sm text-muted-foreground">
                                {account.balance_minor < 0
                                    ? 'A favor'
                                    : 'Debés'}
                            </div>
                            <div
                                className="mt-1 text-xl font-semibold"
                                data-balance
                            >
                                {account.balance.replace('-', '')}
                            </div>
                            {account.overdue_since && (
                                <p className="mt-1 text-sm text-destructive">
                                    {account.overdue} vencidos desde el{' '}
                                    {formatDate(account.overdue_since)}
                                </p>
                            )}
                        </div>
                        {can_pay && (
                            <Button
                                disabled={busy}
                                onClick={() =>
                                    router.post(
                                        pay(organization.id).url,
                                        {},
                                        {
                                            preserveScroll: true,
                                            onStart: () => setBusy(true),
                                            onFinish: () => setBusy(false),
                                        },
                                    )
                                }
                            >
                                Pagar con QR
                            </Button>
                        )}
                    </div>
                </div>

                {intents.length > 0 && (
                    <ul className="divide-y rounded-lg border text-sm">
                        {intents.map((intent) => (
                            <li
                                key={intent.id}
                                className="flex items-center justify-between gap-4 px-4 py-2"
                            >
                                <Link
                                    href={intentShow(intent.id)}
                                    className="font-medium hover:underline"
                                >
                                    Pago por QR de {formatMoney(intent.amount)}
                                </Link>
                                <Badge variant="outline">
                                    {intent.status_label}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                )}

                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title="Cobros"
                        description="Un pago cubre primero lo más antiguo."
                    />
                    {charges.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no hay cobros.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm whitespace-nowrap">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Mes
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Plan y viviendas
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Monto
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Pendiente
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Vence
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Estado
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {charges.map((charge) => (
                                        <tr key={charge.id}>
                                            <td className="px-4 py-2 font-medium">
                                                {charge.period}
                                            </td>
                                            <td className="px-4 py-2">
                                                {charge.plan ?? 'Sin plan'} ·{' '}
                                                {formatNumber(charge.units)}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                {charge.amount}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                {charge.pending}
                                            </td>
                                            <td className="px-4 py-2">
                                                {formatDate(charge.due_date)}
                                            </td>
                                            <td className="px-4 py-2">
                                                <Badge
                                                    variant={
                                                        STATUS[charge.status]
                                                            .variant
                                                    }
                                                >
                                                    {
                                                        STATUS[charge.status]
                                                            .label
                                                    }
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <Heading variant="small" title="Pagos" />
                    {payments.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no hay pagos.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {payments.map((payment) => (
                                <li
                                    key={payment.id}
                                    className="flex items-start justify-between gap-4 px-4 py-2"
                                >
                                    <span className="min-w-0 break-words">
                                        {formatDate(payment.paid_on)} ·{' '}
                                        {payment.method}
                                        {payment.reference && (
                                            <span className="block text-muted-foreground">
                                                Ref. {payment.reference}
                                            </span>
                                        )}
                                    </span>
                                    <span className="font-medium whitespace-nowrap">
                                        {payment.amount}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

OrganizationPlan.layout = {
    breadcrumbs: [{ title: 'Plan y pagos', href: index() }],
};
