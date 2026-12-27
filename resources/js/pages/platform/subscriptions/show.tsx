import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { ChargeLines } from '@/components/tenancy/charge-lines';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { SubscriptionReceipts } from '@/components/tenancy/subscription-receipts';
import type { SubscriptionReceiptRow } from '@/components/tenancy/subscription-receipts';
import { SubscriptionReviews } from '@/components/tenancy/subscription-reviews';
import type { SubscriptionReview } from '@/components/tenancy/subscription-reviews';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate, formatNumber } from '@/lib/format';
import { index, show } from '@/routes/platform/subscriptions';
import * as charges from '@/routes/platform/subscriptions/charges';
import * as payments from '@/routes/platform/subscriptions/payments';
import type {
    Option,
    OrganizationStatus,
    SubscriptionChargeLine,
} from '@/types';

type Voided = { by: string | null; reason: string | null } | null;

type Charge = {
    id: number;
    period: string;
    plan: string | null;
    units: number;
    amount: string;
    lines: SubscriptionChargeLine[];
    due_date: string;
    notes: string | null;
    status: 'paid' | 'partial' | 'pending' | 'overdue' | 'voided';
    pending: string;
    voided: Voided;
};

type Payment = {
    id: number;
    paid_on: string;
    amount: string;
    method: string;
    reference: string | null;
    notes: string | null;
    recorded_by: string | null;
    voided: Voided;
};

type Account = {
    billed: string;
    paid: string;
    balance: string;
    balance_minor: number;
    overdue: string;
    overdue_since: string | null;
};

const STATUS: Record<
    Charge['status'],
    {
        label: string;
        variant: 'secondary' | 'outline' | 'destructive' | 'default';
    }
> = {
    paid: { label: 'Pagado', variant: 'secondary' },
    partial: { label: 'Pago parcial', variant: 'outline' },
    pending: { label: 'Por vencer', variant: 'outline' },
    overdue: { label: 'Vencido', variant: 'destructive' },
    voided: { label: 'Anulado', variant: 'outline' },
};

export default function SubscriptionShow({
    organization,
    account,
    charges: chargeRows,
    payments: paymentRows,
    qr_reviews,
    receipts,
    methods,
    defaults,
}: {
    organization: {
        id: number;
        name: string;
        status: OrganizationStatus;
        contact_email: string | null;
        plan: string | null;
        monthly_price: string | null;
        units: number;
    };
    account: Account;
    charges: Charge[];
    payments: Payment[];
    qr_reviews: SubscriptionReview[];
    receipts: SubscriptionReceiptRow[];
    methods: Option[];
    defaults: { period: string; today: string };
}) {
    const summary = [
        { label: 'Cobrado en total', value: account.billed },
        { label: 'Pagado', value: account.paid },
        {
            label: account.balance_minor < 0 ? 'A favor' : 'Saldo',
            value: account.balance.replace('-', ''),
        },
        {
            label: account.overdue_since
                ? `Vencido desde el ${formatDate(account.overdue_since)}`
                : 'Vencido',
            value: account.overdue,
        },
    ];

    return (
        <>
            <Head title={`Facturación · ${organization.name}`} />

            <div className="space-y-8 p-4">
                <div className="space-y-2">
                    <Heading
                        title={organization.name}
                        description={[
                            organization.plan
                                ? `Plan ${organization.plan}`
                                : 'Sin plan',
                            `${formatNumber(organization.units)} viviendas facturables`,
                            organization.contact_email,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    />
                    <OrganizationStatusBadge status={organization.status} />
                </div>

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {summary.map((item) => (
                        <div key={item.label} className="rounded-xl border p-4">
                            <div className="text-sm text-muted-foreground">
                                {item.label}
                            </div>
                            <div className="mt-1 text-xl font-semibold">
                                {item.value}
                            </div>
                        </div>
                    ))}
                </div>

                <SubscriptionReceipts
                    organizationId={organization.id}
                    receipts={receipts}
                />

                <SubscriptionReviews
                    organizationId={organization.id}
                    reviews={qr_reviews}
                    today={defaults.today}
                />

                <div className="grid gap-6 lg:grid-cols-2">
                    <ChargeForm
                        organizationId={organization.id}
                        defaultPeriod={defaults.period}
                        defaultAmount={organization.monthly_price ?? ''}
                    />
                    <PaymentForm
                        organizationId={organization.id}
                        today={defaults.today}
                        methods={methods}
                    />
                </div>

                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title="Cobros"
                        description="Los pagos cubren los cobros del más viejo al más nuevo."
                    />
                    {chargeRows.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no se le cobró nada.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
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
                                        <th className="px-4 py-2 font-medium">
                                            Vence
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Pendiente
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Estado
                                        </th>
                                        <th className="px-4 py-2" />
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {chargeRows.map((charge) => (
                                        <tr
                                            key={charge.id}
                                            className={
                                                charge.voided
                                                    ? 'text-muted-foreground'
                                                    : ''
                                            }
                                        >
                                            <td className="px-4 py-2 font-medium">
                                                {charge.period}
                                            </td>
                                            <td className="px-4 py-2">
                                                {charge.plan ?? 'Sin plan'} ·{' '}
                                                {formatNumber(charge.units)}
                                                <ChargeLines
                                                    lines={charge.lines}
                                                />
                                                {charge.notes && (
                                                    <span className="block text-xs text-muted-foreground">
                                                        {charge.notes}
                                                    </span>
                                                )}
                                                {charge.voided && (
                                                    <span className="block text-xs">
                                                        Anulado
                                                        {charge.voided.by
                                                            ? ` por ${charge.voided.by}`
                                                            : ''}
                                                        : {charge.voided.reason}
                                                    </span>
                                                )}
                                            </td>
                                            <td
                                                className={`px-4 py-2 text-right ${charge.voided ? 'line-through' : ''}`}
                                            >
                                                {charge.amount}
                                            </td>
                                            <td className="px-4 py-2">
                                                {formatDate(charge.due_date)}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                {charge.voided
                                                    ? '—'
                                                    : charge.pending}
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
                                            <td className="px-4 py-2 text-right">
                                                {!charge.voided && (
                                                    <VoidButton
                                                        url={
                                                            charges.voidMethod([
                                                                organization.id,
                                                                charge.id,
                                                            ]).url
                                                        }
                                                        what={`el cobro de ${charge.period}`}
                                                    />
                                                )}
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
                    {paymentRows.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no registró pagos.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Fecha
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Forma de pago
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Monto
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Registró
                                        </th>
                                        <th className="px-4 py-2" />
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {paymentRows.map((payment) => (
                                        <tr
                                            key={payment.id}
                                            className={
                                                payment.voided
                                                    ? 'text-muted-foreground'
                                                    : ''
                                            }
                                        >
                                            <td className="px-4 py-2">
                                                {formatDate(payment.paid_on)}
                                            </td>
                                            <td className="px-4 py-2">
                                                {payment.method}
                                                {payment.reference &&
                                                    ` · ${payment.reference}`}
                                                {payment.notes && (
                                                    <span className="block text-xs text-muted-foreground">
                                                        {payment.notes}
                                                    </span>
                                                )}
                                                {payment.voided && (
                                                    <span className="block text-xs">
                                                        Anulado
                                                        {payment.voided.by
                                                            ? ` por ${payment.voided.by}`
                                                            : ''}
                                                        :{' '}
                                                        {payment.voided.reason}
                                                    </span>
                                                )}
                                            </td>
                                            <td
                                                className={`px-4 py-2 text-right ${payment.voided ? 'line-through' : ''}`}
                                            >
                                                {payment.amount}
                                            </td>
                                            <td className="px-4 py-2">
                                                {payment.recorded_by ?? '—'}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                {!payment.voided && (
                                                    <VoidButton
                                                        url={
                                                            payments.voidMethod(
                                                                [
                                                                    organization.id,
                                                                    payment.id,
                                                                ],
                                                            ).url
                                                        }
                                                        what={`el pago del ${formatDate(payment.paid_on)}`}
                                                    />
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

function ChargeForm({
    organizationId,
    defaultPeriod,
    defaultAmount,
}: {
    organizationId: number;
    defaultPeriod: string;
    defaultAmount: string;
}) {
    const form = useForm({
        period: defaultPeriod,
        amount: defaultAmount,
        due_date: '',
        notes: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(charges.store(organizationId).url, {
            preserveScroll: true,
            onSuccess: () => form.reset('notes', 'due_date'),
        });
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-xl border p-4"
            data-form="charge"
        >
            <Heading
                variant="small"
                title="Cobrar un mes"
                description="El monto sugerido es el precio del plan. Sin vencimiento, vence el 10 del mes siguiente."
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="period" label="Mes" error={form.errors.period}>
                    <Input
                        id="period"
                        type="month"
                        value={form.data.period}
                        onChange={(event) =>
                            form.setData('period', event.target.value)
                        }
                        required
                    />
                </Field>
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
                <Field id="due_date" label="Vence" error={form.errors.due_date}>
                    <Input
                        id="due_date"
                        type="date"
                        value={form.data.due_date}
                        onChange={(event) =>
                            form.setData('due_date', event.target.value)
                        }
                    />
                </Field>
                <Field id="charge_notes" label="Nota" error={form.errors.notes}>
                    <Input
                        id="charge_notes"
                        value={form.data.notes}
                        maxLength={500}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </Field>
            </div>
            <Button type="submit" disabled={form.processing}>
                Registrar cobro
            </Button>
        </form>
    );
}

function PaymentForm({
    organizationId,
    today,
    methods,
}: {
    organizationId: number;
    today: string;
    methods: Option[];
}) {
    const form = useForm({
        amount: '',
        paid_on: today,
        method: methods[0]?.value ?? 'transfer',
        reference: '',
        notes: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(payments.store(organizationId).url, {
            preserveScroll: true,
            onSuccess: () => form.reset('amount', 'reference', 'notes'),
        });
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-xl border p-4"
            data-form="payment"
        >
            <Heading
                variant="small"
                title="Registrar un pago"
                description="Si paga de más, queda a favor para los meses siguientes."
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="payment_amount"
                    label="Monto (Bs.)"
                    error={form.errors.amount}
                >
                    <Input
                        id="payment_amount"
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(event) =>
                            form.setData('amount', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field id="paid_on" label="Fecha" error={form.errors.paid_on}>
                    <Input
                        id="paid_on"
                        type="date"
                        value={form.data.paid_on}
                        max={today}
                        onChange={(event) =>
                            form.setData('paid_on', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id="method"
                    label="Forma de pago"
                    error={form.errors.method}
                >
                    <NativeSelect
                        id="method"
                        value={form.data.method}
                        onChange={(event) =>
                            form.setData('method', event.target.value)
                        }
                    >
                        {methods.map((method) => (
                            <option key={method.value} value={method.value}>
                                {method.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="reference"
                    label="Referencia"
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
            </div>
            <Field id="payment_notes" label="Nota" error={form.errors.notes}>
                <Input
                    id="payment_notes"
                    value={form.data.notes}
                    maxLength={500}
                    onChange={(event) =>
                        form.setData('notes', event.target.value)
                    }
                />
            </Field>
            <Button type="submit" disabled={form.processing}>
                Registrar pago
            </Button>
        </form>
    );
}

function VoidButton({ url, what }: { url: string; what: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(url, {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="ghost" size="sm">
                    Anular
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Anular {what}</DialogTitle>
                        <DialogDescription>
                            No se borra: queda en la cuenta, tachado, con el
                            motivo.
                        </DialogDescription>
                    </DialogHeader>
                    <Field
                        id="reason"
                        label="Motivo"
                        error={form.errors.reason}
                    >
                        <Input
                            id="reason"
                            value={form.data.reason}
                            maxLength={300}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <DialogFooter>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={form.processing}
                        >
                            Anular
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

SubscriptionShow.layout = (props: {
    organization: { id: number; name: string };
}) => ({
    breadcrumbs: [
        { title: 'Facturación', href: index() },
        { title: props.organization.name, href: show(props.organization.id) },
    ],
});
