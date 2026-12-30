import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import { ChargeLines } from '@/components/tenancy/charge-lines';
import { NativeSelect } from '@/components/tenancy/native-select';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { Badge } from '@/components/ui/badge';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import { guide, index, pay, show } from '@/routes/organization';
import * as planChangeRoutes from '@/routes/organization/plan-change';
import * as receiptRoutes from '@/routes/organization/receipts';
import { show as intentShow } from '@/routes/organization/payments';
import type { OrganizationStatus, SubscriptionChargeLine } from '@/types';

type Charge = {
    id: number;
    period: string;
    plan: string | null;
    units: number;
    amount: string;
    lines: SubscriptionChargeLine[];
    pending: string;
    due_date: string;
    status: 'paid' | 'partial' | 'pending' | 'overdue';
};

type Receipt = {
    id: number;
    paid_on: string;
    amount: string;
    reference: string | null;
    receipt_name: string;
    status: 'pending' | 'approved' | 'rejected';
    status_label: string;
    reject_reason: string | null;
};

type Bank = {
    bank: string;
    holder: string;
    account: string;
    tax_id: string | null;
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

type PlanChange = {
    from: string;
    next: {
        name: string;
        monthly_price: string | null;
        from: string | null;
    } | null;
    plans: {
        id: number;
        name: string;
        max_units: number | null;
        monthly_price: string;
        unit_price: string | null;
        current: boolean;
    }[];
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
    bank,
    receipts,
    receipt_max_kb,
    today,
    plan_change,
}: {
    organization: {
        id: number;
        name: string;
        status: OrganizationStatus;
        reject_reason: string | null;
        plan: string | null;
        is_demo: boolean;
        monthly_price: string | null;
        unit_price: string | null;
        units: number;
        max_units: number | null;
        usage_rate: string | null;
    };
    organizations: { value: number; label: string }[];
    plan_change: PlanChange;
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
    bank: Bank | null;
    receipts: Receipt[];
    receipt_max_kb: number;
    today: string;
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
                    {organization.status === 'active' && (
                        <Link
                            href={guide(organization.id)}
                            className="text-sm underline underline-offset-4"
                        >
                            Primeros pasos
                        </Link>
                    )}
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

                {organization.status === 'pending' && (
                    <div className="space-y-2 rounded-lg border p-4 text-sm">
                        <OrganizationStatusBadge status={organization.status} />
                        <p>
                            Recibimos tu registro. Pagá el primer mes por QR o
                            por transferencia con el comprobante. Cuando lo
                            revisemos te damos el alta y te llega un correo.
                        </p>
                    </div>
                )}

                {organization.status === 'rejected' && (
                    <div className="space-y-2 rounded-lg border p-4 text-sm">
                        <OrganizationStatusBadge status={organization.status} />
                        <p>
                            Tu solicitud no fue aprobada. Motivo:{' '}
                            {organization.reject_reason}
                        </p>
                        {account.balance_minor < 0 && (
                            <p>
                                Te devolvemos {account.balance.replace('-', '')}{' '}
                                por transferencia.
                            </p>
                        )}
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
                        {organization.is_demo && (
                            <p className="mt-1 text-sm" data-demo>
                                Plan Demo: sin cobro. Los datos se reinician el
                                1.º de cada mes.
                            </p>
                        )}
                        <p className="mt-1 text-sm">
                            {organization.monthly_price &&
                                `${organization.monthly_price} por mes · `}
                            {organization.unit_price &&
                                `${organization.unit_price} por vivienda · `}
                            {formatNumber(organization.units)}
                            {organization.max_units === null
                                ? ' viviendas'
                                : ` de ${formatNumber(organization.max_units)} viviendas`}
                        </p>
                        {organization.usage_rate && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                Más el {organization.usage_rate} de lo que
                                recauda cada condominio, que se cobra al mes
                                siguiente.
                            </p>
                        )}
                        {exceeded && (
                            <p className="mt-1 text-sm font-medium text-destructive">
                                Superaste el tope de tu plan.
                            </p>
                        )}
                    </div>
                    <div
                        className="space-y-3 rounded-xl border p-4"
                        hidden={organization.is_demo}
                    >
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

                {organization.status === 'active' && !organization.is_demo && (
                    <ChangePlan
                        organizationId={organization.id}
                        change={plan_change}
                    />
                )}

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

                {account.balance_minor > 0 && (
                    <ReceiptForm
                        organizationId={organization.id}
                        bank={bank}
                        maxKb={receipt_max_kb}
                        today={today}
                    />
                )}

                {receipts.length > 0 && (
                    <section className="space-y-3">
                        <Heading
                            variant="small"
                            title="Transferencias avisadas"
                        />
                        <ul className="divide-y rounded-lg border text-sm">
                            {receipts.map((receipt) => (
                                <li
                                    key={receipt.id}
                                    className="flex items-start justify-between gap-4 px-4 py-2"
                                >
                                    <span className="min-w-0 break-words">
                                        {formatDate(receipt.paid_on)} ·{' '}
                                        {receipt.amount}
                                        <a
                                            href={
                                                receiptRoutes.show({
                                                    organization:
                                                        organization.id,
                                                    receipt: receipt.id,
                                                }).url
                                            }
                                            className="block text-muted-foreground hover:underline"
                                        >
                                            {receipt.receipt_name}
                                        </a>
                                        {receipt.reject_reason && (
                                            <span className="block text-destructive">
                                                Motivo: {receipt.reject_reason}
                                            </span>
                                        )}
                                    </span>
                                    <Badge
                                        variant={
                                            receipt.status === 'rejected'
                                                ? 'destructive'
                                                : 'outline'
                                        }
                                    >
                                        {receipt.status_label}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    </section>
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
                                                <ChargeLines
                                                    lines={charge.lines}
                                                />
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

/** X3: avisar una transferencia con el comprobante. */
/** X6: otro plan desde el mes siguiente, o cancelar el pedido. */
function ChangePlan({
    organizationId,
    change,
}: {
    organizationId: number;
    change: PlanChange;
}) {
    const options = change.plans.filter((plan) => !plan.current);
    const form = useForm({ plan_id: options[0]?.id ?? 0 });

    if (change.next) {
        return (
            <section
                className="space-y-3 rounded-lg border p-4 text-sm"
                data-plan-change
            >
                <Heading variant="small" title="Cambio de plan" />
                <p>
                    Desde el {formatDate(change.next.from ?? change.from)} pasás
                    a <strong>{change.next.name}</strong>
                    {change.next.monthly_price &&
                        `, ${change.next.monthly_price} por mes`}
                    . Hasta entonces seguís con el tuyo.
                </p>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => {
                        if (confirm('¿Cancelar el cambio de plan?')) {
                            router.delete(
                                planChangeRoutes.destroy(organizationId).url,
                                { preserveScroll: true },
                            );
                        }
                    }}
                >
                    Cancelar el cambio
                </Button>
            </section>
        );
    }

    if (options.length === 0) {
        return null;
    }

    return (
        <section
            className="space-y-3 rounded-lg border p-4 text-sm"
            data-plan-change
        >
            <Heading
                variant="small"
                title="Cambiar de plan"
                description={`Rige desde el ${formatDate(change.from)}: este mes ya está cobrado con tu plan.`}
            />
            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.post(planChangeRoutes.store(organizationId).url, {
                        preserveScroll: true,
                    });
                }}
                className="flex flex-wrap items-end gap-3"
            >
                <Field id="plan_id" label="Plan" error={form.errors.plan_id}>
                    <NativeSelect
                        id="plan_id"
                        value={form.data.plan_id}
                        onChange={(event) =>
                            form.setData('plan_id', Number(event.target.value))
                        }
                        className="sm:w-72"
                    >
                        {options.map((plan) => (
                            <option key={plan.id} value={plan.id}>
                                {plan.name} · {plan.monthly_price} por mes
                                {plan.unit_price &&
                                    ` + ${plan.unit_price} por vivienda`}
                                {plan.max_units === null
                                    ? ''
                                    : ` · hasta ${formatNumber(plan.max_units)} viviendas`}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Button type="submit" disabled={form.processing}>
                    Cambiar desde el {formatDate(change.from)}
                </Button>
            </form>
        </section>
    );
}

function ReceiptForm({
    organizationId,
    bank,
    maxKb,
    today,
}: {
    organizationId: number;
    bank: Bank | null;
    maxKb: number;
    today: string;
}) {
    const form = useForm<{
        amount: string;
        paid_on: string;
        reference: string;
        receipt: File | null;
    }>({ amount: '', paid_on: today, reference: '', receipt: null });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(receiptRoutes.store(organizationId).url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-xl border p-4"
            data-form="receipt"
        >
            <Heading
                variant="small"
                title="¿Pagaste por transferencia?"
                description="Avisanos con el comprobante y lo registramos cuando lo revisemos."
            />
            {bank && (
                <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]">
                    <dt className="text-muted-foreground">Banco</dt>
                    <dd>{bank.bank}</dd>
                    <dt className="text-muted-foreground">Titular</dt>
                    <dd>{bank.holder}</dd>
                    <dt className="text-muted-foreground">Cuenta</dt>
                    <dd className="font-medium">{bank.account}</dd>
                    {bank.tax_id && (
                        <>
                            <dt className="text-muted-foreground">NIT</dt>
                            <dd>{bank.tax_id}</dd>
                        </>
                    )}
                </dl>
            )}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="amount"
                    label="Monto (Bs.)"
                    error={form.errors.amount}
                >
                    <Input
                        id="amount"
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(event) =>
                            form.setData('amount', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id="paid_on"
                    label="Fecha de pago"
                    error={form.errors.paid_on}
                >
                    <Input
                        id="paid_on"
                        type="date"
                        max={today}
                        value={form.data.paid_on}
                        onChange={(event) =>
                            form.setData('paid_on', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id="reference"
                    label="N.º de la transferencia"
                    error={form.errors.reference}
                >
                    <Input
                        id="reference"
                        value={form.data.reference}
                        maxLength={100}
                        onChange={(event) =>
                            form.setData('reference', event.target.value)
                        }
                    />
                </Field>
                <Field
                    id="receipt"
                    label="Comprobante"
                    hint={`Foto o PDF, hasta ${Math.round(maxKb / 1024)} MB.`}
                    error={form.errors.receipt}
                >
                    <Input
                        id="receipt"
                        type="file"
                        accept="image/jpeg,image/png,image/webp,application/pdf"
                        onChange={(event) =>
                            form.setData(
                                'receipt',
                                event.target.files?.[0] ?? null,
                            )
                        }
                        required
                    />
                </Field>
            </div>
            <Button type="submit" variant="outline" disabled={form.processing}>
                Enviar el comprobante
            </Button>
        </form>
    );
}

OrganizationPlan.layout = {
    breadcrumbs: [{ title: 'Plan y pagos', href: index() }],
};
