import { Head, Link, useForm } from '@inertiajs/react';
import { TreasuryField } from '@/components/billing/treasury-field';
import { TreasuryMove } from '@/components/billing/treasury-move';
import type { TreasuryForms } from '@/lib/treasuries';
import type { FormEvent } from 'react';
import { chargeStatusVariant } from '@/components/billing/charges-tabs';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { show as chargeShow } from '@/routes/condominium/billing/charges';
import { store as refundStore } from '@/routes/condominium/billing/refunds';
import {
    index,
    pdf,
    receipt,
    show,
} from '@/routes/condominium/billing/payments';
import type {
    Option,
    PaymentAllocationRow,
    PaymentDetail,
    PaymentLedgerEntry,
    RefundRow,
} from '@/types';

export default function PaymentShow({
    payment,
    allocations,
    unit_credit,
    refunds,
    methods,
    treasuries,
    today,
    can,
    entries,
}: {
    payment: PaymentDetail;
    allocations: PaymentAllocationRow[];
    unit_credit: number;
    refunds: RefundRow[];
    methods: Option[];
    treasuries: TreasuryForms;
    today: string;
    can: { refund: boolean; move: boolean };
    entries: PaymentLedgerEntry[];
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const timezone = tenant?.timezone;

    return (
        <>
            <Head title={`Abono ${payment.unit}`} />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={`Recibo N.º ${payment.receipt_number} · ${payment.unit} · ${formatMoney(payment.amount, currency)}`}
                        description={`${payment.method_label} del ${formatDate(payment.paid_on)}${payment.reference ? ` · Ref. ${payment.reference}` : ''}`}
                    />
                    <Button asChild>
                        <a
                            href={pdf(payment.id).url}
                            target="_blank"
                            rel="noopener"
                        >
                            Recibo PDF
                        </a>
                    </Button>
                </div>

                <dl className="grid gap-4 text-sm sm:grid-cols-4">
                    <div>
                        <dt className="text-muted-foreground">Cubrió cargos</dt>
                        <dd className="font-medium">
                            {formatMoney(payment.allocated, currency)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Queda a favor</dt>
                        <dd className="font-medium">
                            {formatMoney(payment.unallocated, currency)}
                            {payment.refunded > 0 && (
                                <span className="block font-normal text-muted-foreground">
                                    {formatMoney(payment.refunded, currency)}{' '}
                                    reintegrado
                                </span>
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Caja</dt>
                        <dd>
                            <TreasuryMove
                                kind="payment"
                                id={payment.id}
                                treasuryId={payment.treasury_id}
                                treasury={payment.treasury}
                                treasuries={treasuries}
                                canMove={can.move}
                            />
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Registrado</dt>
                        <dd>
                            {formatDateTime(payment.created_at, timezone)}
                            {payment.recorded_by
                                ? ` · ${payment.recorded_by}`
                                : ''}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Comprobante</dt>
                        <dd>
                            {payment.has_receipt ? (
                                <a
                                    href={receipt(payment.id).url}
                                    className="hover:underline"
                                >
                                    {payment.receipt_name ?? 'Bajar'}
                                </a>
                            ) : (
                                'Sin comprobante'
                            )}
                        </dd>
                    </div>
                </dl>

                {payment.notes && (
                    <p className="text-sm text-muted-foreground">
                        {payment.notes}
                    </p>
                )}

                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title="Cargos que cubrió"
                        description={
                            unit_credit > 0
                                ? `La unidad tiene ${formatMoney(unit_credit, currency)} a favor: cubren los cargos que lleguen.`
                                : 'Del más antiguo al más nuevo.'
                        }
                    />
                    {allocations.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {payment.refunded > 0
                                ? 'Todavía no cubrió ningún cargo.'
                                : 'Todavía no cubrió ningún cargo: todo quedó a favor.'}
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Cargo
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Período
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Cubierto
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Estado del cargo
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {allocations.map((allocation) => (
                                        <tr
                                            key={allocation.id}
                                            className="border-t"
                                        >
                                            <td className="px-4 py-2">
                                                <Link
                                                    href={chargeShow(
                                                        allocation.charge_id,
                                                    )}
                                                    className="hover:underline"
                                                >
                                                    {allocation.account} ·{' '}
                                                    {allocation.concept}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-2">
                                                {monthLabel(allocation.period)}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                {formatMoney(
                                                    allocation.amount,
                                                    currency,
                                                )}
                                            </td>
                                            <td className="px-4 py-2">
                                                <Badge
                                                    variant={chargeStatusVariant(
                                                        allocation.charge_status,
                                                    )}
                                                >
                                                    {
                                                        allocation.charge_status_label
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

                {(refunds.length > 0 ||
                    (can.refund && payment.unallocated > 0)) && (
                    <section className="space-y-3">
                        <Heading
                            variant="small"
                            title="Reintegros"
                            description="Lo que se le devolvió a la unidad de lo que este abono dejó a favor."
                        />
                        {refunds.length > 0 && (
                            <ul className="divide-y rounded-lg border text-sm">
                                {refunds.map((refund) => (
                                    <li
                                        key={refund.id}
                                        className="flex flex-wrap justify-between gap-3 px-4 py-2"
                                    >
                                        <span>
                                            {formatDate(refund.refunded_on)} ·{' '}
                                            {refund.reason}
                                            <span className="block text-muted-foreground">
                                                {refund.method_label}
                                                {refund.reference
                                                    ? ` · Ref. ${refund.reference}`
                                                    : ''}
                                                {refund.recorded_by
                                                    ? ` · ${refund.recorded_by}`
                                                    : ''}
                                            </span>
                                            <span className="block text-muted-foreground">
                                                Caja:{' '}
                                                <TreasuryMove
                                                    kind="refund"
                                                    id={refund.id}
                                                    treasuryId={
                                                        refund.treasury_id
                                                    }
                                                    treasury={refund.treasury}
                                                    treasuries={treasuries}
                                                    canMove={can.move}
                                                />
                                            </span>
                                        </span>
                                        <span className="font-medium">
                                            {formatMoney(
                                                refund.amount,
                                                currency,
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {can.refund && payment.unallocated > 0 && (
                            <RefundForm
                                key={payment.unallocated}
                                payment={payment}
                                methods={methods}
                                treasuries={treasuries}
                                today={today}
                            />
                        )}
                    </section>
                )}

                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title="Asientos en el libro"
                        description="Lo que cubre un cargo se acredita en su cuenta; lo que queda a favor, en EXPEN; un reintegro se debita de EXPEN."
                    />
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Fecha
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Cuenta
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Movimiento
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Detalle
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Monto
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {entries.map((entry) => (
                                    <tr key={entry.id} className="border-t">
                                        <td className="px-4 py-2">
                                            {formatDateTime(
                                                entry.occurred_at,
                                                timezone,
                                            )}
                                        </td>
                                        <td className="px-4 py-2">
                                            {entry.account}
                                        </td>
                                        <td className="px-4 py-2">
                                            {entry.direction_label}
                                        </td>
                                        <td className="px-4 py-2 text-muted-foreground">
                                            {entry.description ?? '—'}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {entry.direction === 'credit'
                                                ? '−'
                                                : ''}
                                            {formatMoney(
                                                entry.amount,
                                                currency,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <Button variant="outline" asChild>
                    <Link href={index()}>Volver a los abonos</Link>
                </Button>
            </div>
        </>
    );
}

function RefundForm({
    payment,
    methods,
    treasuries,
    today,
}: {
    payment: PaymentDetail;
    methods: Option[];
    treasuries: TreasuryForms;
    today: string;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const form = useForm({
        method: payment.method,
        treasury_id: '',
        amount: (payment.unallocated / 100).toFixed(2),
        refunded_on: today,
        reason: '',
        reference: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (
            confirm(
                `¿Registrar el reintegro de ${form.data.amount} a ${payment.unit}? No se puede editar después.`,
            )
        ) {
            // Al volver, el saldo cambió y el formulario se arma de nuevo con lo que queda.
            form.post(refundStore(payment.id).url, { preserveScroll: true });
        }
    };

    return (
        <form onSubmit={submit} className="space-y-4 rounded-lg border p-4">
            <p className="text-sm text-muted-foreground">
                Se puede devolver hasta{' '}
                {formatMoney(payment.unallocated, currency)}. Deja de estar a
                favor y no cubre cargos que lleguen después.
            </p>
            <div className="grid gap-4 sm:grid-cols-3">
                <Field
                    id="refund_amount"
                    label="Monto"
                    error={form.errors.amount}
                >
                    <Input
                        id="refund_amount"
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(event) =>
                            form.setData('amount', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id="refunded_on"
                    label="Fecha"
                    error={form.errors.refunded_on}
                >
                    <Input
                        id="refunded_on"
                        type="date"
                        min={payment.paid_on}
                        max={today}
                        value={form.data.refunded_on}
                        onChange={(event) =>
                            form.setData('refunded_on', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id="refund_method"
                    label="Devuelto por"
                    error={form.errors.method}
                >
                    <NativeSelect
                        id="refund_method"
                        value={form.data.method}
                        onChange={(event) =>
                            form.setData(
                                'method',
                                event.target.value as PaymentDetail['method'],
                            )
                        }
                    >
                        {methods.map((method) => (
                            <option key={method.value} value={method.value}>
                                {method.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <TreasuryField
                    treasuries={treasuries}
                    method={form.data.method}
                    value={form.data.treasury_id}
                    onChange={(value) => form.setData('treasury_id', value)}
                    error={form.errors.treasury_id}
                />
                <div className="sm:col-span-2">
                    <Field
                        id="reason"
                        label="Motivo"
                        error={form.errors.reason}
                    >
                        <Input
                            id="reason"
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            maxLength={255}
                            required
                        />
                    </Field>
                </div>
                <Field
                    id="refund_reference"
                    label="Referencia"
                    error={form.errors.reference}
                >
                    <Input
                        id="refund_reference"
                        value={form.data.reference}
                        onChange={(event) =>
                            form.setData('reference', event.target.value)
                        }
                        maxLength={100}
                    />
                </Field>
            </div>
            <Button type="submit" variant="outline" disabled={form.processing}>
                Registrar reintegro
            </Button>
        </form>
    );
}

PaymentShow.layout = (props: { payment: PaymentDetail }) => ({
    breadcrumbs: [
        { title: 'Abonos', href: index() },
        {
            title: `Recibo ${props.payment.receipt_number}`,
            href: show(props.payment.id),
        },
    ],
});
