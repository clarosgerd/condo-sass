import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import {
    index as payments,
    show as paymentShow,
} from '@/routes/condominium/billing/payments';
import {
    apply,
    index,
    refund,
    refunded,
    show,
} from '@/routes/condominium/billing/qr-payments';
import type { QrPaymentDetail } from '@/types';

type NumberOption = { value: number; label: string };

/** W2 (PAY-05): un pago por QR y, si no se registró solo, qué hacer con él. */
export default function QrPaymentShow({
    payment,
    unit_debt,
    unit_credit,
    unit_id,
    units,
    today,
    can,
}: {
    payment: QrPaymentDetail;
    unit_debt: number;
    unit_credit: number;
    unit_id: number | null;
    units: NumberOption[];
    today: string;
    can: { resolve: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const timezone = tenant?.timezone;
    // Otra persona lo resolvió mientras tanto.
    const stale = usePage().props.errors.intent;

    return (
        <>
            <Head title={`Pago por QR ${payment.unit}`} />

            <div className="max-w-4xl space-y-6 p-4">
                {stale && <AlertError errors={[stale]} />}

                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={`${payment.unit} · ${formatMoney(payment.paid_amount ?? payment.amount, currency)}`}
                        description={`Ref. ${payment.reference}`}
                    />
                    <Badge
                        variant={
                            payment.needs_review || payment.to_refund
                                ? 'destructive'
                                : 'secondary'
                        }
                    >
                        {payment.status_label}
                    </Badge>
                </div>

                {payment.review_label && (
                    <p className="rounded-lg border p-4 text-sm">
                        No se registró solo. Motivo: {payment.review_label}.
                    </p>
                )}

                <dl className="grid gap-4 text-sm sm:grid-cols-4">
                    <div>
                        <dt className="text-muted-foreground">Residente</dt>
                        <dd>
                            {payment.resident ?? '—'}
                            {payment.resident_email && (
                                <span className="block break-words text-muted-foreground">
                                    {payment.resident_email}
                                </span>
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Monto del QR</dt>
                        <dd>{formatMoney(payment.amount, currency)}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Recibido</dt>
                        <dd className="font-medium">
                            {payment.paid_amount === null
                                ? '—'
                                : formatMoney(payment.paid_amount, currency)}
                            {payment.paid_at && (
                                <span className="block font-normal text-muted-foreground">
                                    {formatDateTime(payment.paid_at, timezone)}
                                </span>
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">
                            La unidad debe hoy
                        </dt>
                        <dd className="font-medium">
                            {formatMoney(unit_debt, currency)}
                            {unit_credit > 0 && (
                                <span className="block font-normal text-muted-foreground">
                                    {formatMoney(unit_credit, currency)} a favor
                                </span>
                            )}
                        </dd>
                    </div>
                </dl>

                {payment.resolved_at && (
                    <div className="space-y-1 rounded-lg border p-4 text-sm">
                        <p>
                            {payment.to_refund
                                ? 'Marcado para devolver'
                                : payment.status_label}{' '}
                            el {formatDateTime(payment.resolved_at, timezone)}
                            {payment.resolved_by
                                ? ` por ${payment.resolved_by}`
                                : ''}
                            .
                        </p>
                        {payment.resolution_note && (
                            <p>Motivo: {payment.resolution_note}</p>
                        )}
                        {payment.refunded_on && (
                            <p>
                                Se devolvió el {formatDate(payment.refunded_on)}
                                {payment.refund_reference
                                    ? ` · Ref. ${payment.refund_reference}`
                                    : ''}
                            </p>
                        )}
                    </div>
                )}

                {payment.payment_id !== null && (
                    <p className="text-sm">
                        <Link
                            href={paymentShow(payment.payment_id)}
                            className="font-medium hover:underline"
                        >
                            Abono con el recibo N.º {payment.receipt_number}
                        </Link>
                    </p>
                )}

                {can.resolve && (
                    <ResolveForms
                        key={payment.status_label}
                        payment={payment}
                        unitId={unit_id}
                        units={units}
                        today={today}
                    />
                )}

                <Button variant="outline" asChild>
                    <Link href={index()}>Volver a los pagos por QR</Link>
                </Button>
            </div>
        </>
    );
}

function ResolveForms({
    payment,
    unitId,
    units,
    today,
}: {
    payment: QrPaymentDetail;
    unitId: number | null;
    units: NumberOption[];
    today: string;
}) {
    const { tenant } = useTenant();
    const amount = formatMoney(
        payment.paid_amount ?? 0,
        tenant?.currency ?? 'BOB',
    );
    const applying = useForm({
        unit_id: unitId === null ? '' : String(unitId),
    });
    const returning = useForm({ reason: '' });
    const confirming = useForm({ refunded_on: today, reference: '' });
    const busy =
        applying.processing || returning.processing || confirming.processing;

    const doApply = (event: FormEvent) => {
        event.preventDefault();
        const unit = units.find(
            (option) => String(option.value) === applying.data.unit_id,
        )?.label;

        if (
            confirm(
                `¿Aplicar ${amount} a ${unit}? Se registra el abono con su recibo.`,
            )
        ) {
            applying.post(apply(payment.id).url, { preserveScroll: true });
        }
    };

    const doReturn = (event: FormEvent) => {
        event.preventDefault();
        returning.post(refund(payment.id).url, { preserveScroll: true });
    };

    const doConfirm = (event: FormEvent) => {
        event.preventDefault();
        confirming.post(refunded(payment.id).url, { preserveScroll: true });
    };

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <form
                onSubmit={doApply}
                className="space-y-3 rounded-lg border p-4"
            >
                <Heading
                    variant="small"
                    title="Aplicar a una unidad"
                    description={`Registra un abono de ${amount}, lo que entró. Cubre los cargos más antiguos y, si sobra, queda a favor.`}
                />
                <Field
                    id="unit_id"
                    label="Unidad"
                    error={applying.errors.unit_id}
                >
                    <NativeSelect
                        id="unit_id"
                        value={applying.data.unit_id}
                        onChange={(event) =>
                            applying.setData('unit_id', event.target.value)
                        }
                        required
                    >
                        <option value="">Elegí una unidad</option>
                        {units.map((unit) => (
                            <option key={unit.value} value={unit.value}>
                                {unit.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Button type="submit" disabled={busy}>
                    Aplicar
                </Button>
            </form>

            {payment.to_refund ? (
                <form
                    onSubmit={doConfirm}
                    className="space-y-3 rounded-lg border p-4"
                >
                    <Heading
                        variant="small"
                        title="Confirmar la devolución"
                        description={`Cuando ya devolviste ${amount} desde el banco.`}
                    />
                    <Field
                        id="refunded_on"
                        label="Fecha"
                        error={confirming.errors.refunded_on}
                    >
                        <Input
                            id="refunded_on"
                            type="date"
                            max={today}
                            value={confirming.data.refunded_on}
                            onChange={(event) =>
                                confirming.setData(
                                    'refunded_on',
                                    event.target.value,
                                )
                            }
                            required
                        />
                    </Field>
                    <Field
                        id="reference"
                        label="Referencia"
                        hint="N.º de la transferencia."
                        error={confirming.errors.reference}
                    >
                        <Input
                            id="reference"
                            value={confirming.data.reference}
                            onChange={(event) =>
                                confirming.setData(
                                    'reference',
                                    event.target.value,
                                )
                            }
                            maxLength={100}
                        />
                    </Field>
                    <Button type="submit" disabled={busy}>
                        Ya se devolvió
                    </Button>
                </form>
            ) : (
                <form
                    onSubmit={doReturn}
                    className="space-y-3 rounded-lg border p-4"
                >
                    <Heading
                        variant="small"
                        title="Devolver"
                        description="Queda marcado hasta que confirmes la devolución, que se hace desde el banco. El residente recibe el motivo."
                    />
                    <Field
                        id="reason"
                        label="Motivo"
                        error={returning.errors.reason}
                    >
                        <Input
                            id="reason"
                            value={returning.data.reason}
                            onChange={(event) =>
                                returning.setData('reason', event.target.value)
                            }
                            maxLength={255}
                            required
                        />
                    </Field>
                    <Button type="submit" variant="destructive" disabled={busy}>
                        Marcar para devolver
                    </Button>
                </form>
            )}
        </div>
    );
}

QrPaymentShow.layout = (props: { payment: QrPaymentDetail }) => ({
    breadcrumbs: [
        { title: 'Abonos', href: payments() },
        { title: 'Pagos por QR', href: index() },
        { title: props.payment.unit, href: show(props.payment.id) },
    ],
});
