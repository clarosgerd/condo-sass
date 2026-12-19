import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { requestStatusVariant } from '@/components/billing/payments-tabs';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import {
    approve,
    index,
    receipt,
    reject,
    show,
} from '@/routes/condominium/billing/payment-requests';
import {
    index as payments,
    show as paymentShow,
} from '@/routes/condominium/billing/payments';
import type { PaymentRequestDetail } from '@/types';

export default function PaymentRequestShow({
    request,
    unit_debt,
    unit_credit,
    can,
}: {
    request: PaymentRequestDetail;
    unit_debt: number;
    unit_credit: number;
    can: { review: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const timezone = tenant?.timezone;
    // "Ya fue revisada": otra persona la aprobó o rechazó mientras tanto.
    const stale = usePage().props.errors.request;

    return (
        <>
            <Head title={`Solicitud ${request.unit}`} />

            <div className="max-w-4xl space-y-6 p-4">
                {stale && <AlertError errors={[stale]} />}

                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={`${request.unit} · ${formatMoney(request.amount, currency)}`}
                        description={`${request.method_label} del ${formatDate(request.paid_on)}${request.reference ? ` · Ref. ${request.reference}` : ''}`}
                    />
                    <Badge variant={requestStatusVariant(request.status)}>
                        {request.status_label}
                    </Badge>
                </div>

                <dl className="grid gap-4 text-sm sm:grid-cols-4">
                    <div>
                        <dt className="text-muted-foreground">Residente</dt>
                        <dd>
                            {request.submitter ?? '—'}
                            {request.submitter_email && (
                                <span className="block text-muted-foreground">
                                    {request.submitter_email}
                                </span>
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Recibida</dt>
                        <dd>{formatDateTime(request.created_at, timezone)}</dd>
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
                    <div>
                        <dt className="text-muted-foreground">Comprobante</dt>
                        <dd>
                            <a
                                href={receipt(request.id).url}
                                className="hover:underline"
                            >
                                {request.receipt_name}
                            </a>
                        </dd>
                    </div>
                </dl>

                {request.notes && (
                    <p className="text-sm text-muted-foreground">
                        {request.notes}
                    </p>
                )}

                {request.status === 'approved' &&
                    request.payment_id !== null && (
                        <p className="rounded-lg border p-4 text-sm">
                            Aprobada el{' '}
                            {formatDateTime(request.reviewed_at, timezone)}
                            {request.reviewed_by
                                ? ` por ${request.reviewed_by}`
                                : ''}
                            . Se registró el{' '}
                            <Link
                                href={paymentShow(request.payment_id)}
                                className="font-medium hover:underline"
                            >
                                abono con el recibo N.º {request.receipt_number}
                            </Link>
                            .
                        </p>
                    )}

                {request.status === 'rejected' && (
                    <p className="rounded-lg border border-destructive/40 p-4 text-sm">
                        Rechazada el{' '}
                        {formatDateTime(request.reviewed_at, timezone)}
                        {request.reviewed_by
                            ? ` por ${request.reviewed_by}`
                            : ''}
                        : {request.rejection_reason}
                    </p>
                )}

                {can.review && <ReviewForms request={request} />}

                <Button variant="outline" asChild>
                    <Link href={index()}>Volver a las solicitudes</Link>
                </Button>
            </div>
        </>
    );
}

function ReviewForms({ request }: { request: PaymentRequestDetail }) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const approval = useForm({});
    const rejection = useForm({ reason: '' });

    const doApprove = () => {
        if (
            confirm(
                `¿Aprobar el pago de ${formatMoney(request.amount, currency)} para ${request.unit}? Se registra el abono con su recibo.`,
            )
        ) {
            approval.post(approve(request.id).url, { preserveScroll: true });
        }
    };

    const doReject = (event: FormEvent) => {
        event.preventDefault();
        rejection.post(reject(request.id).url, { preserveScroll: true });
    };

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <section className="space-y-3 rounded-lg border p-4">
                <Heading
                    variant="small"
                    title="Aprobar"
                    description="Revisá el comprobante. Se registra el abono con los datos de la solicitud y cubre los cargos más antiguos de la unidad."
                />
                <Button
                    type="button"
                    onClick={doApprove}
                    disabled={approval.processing || rejection.processing}
                >
                    Aprobar y registrar abono
                </Button>
            </section>

            <form
                onSubmit={doReject}
                className="space-y-3 rounded-lg border p-4"
            >
                <Heading
                    variant="small"
                    title="Rechazar"
                    description="El residente recibe el motivo por correo."
                />
                <Field
                    id="reason"
                    label="Motivo"
                    error={rejection.errors.reason}
                >
                    <Input
                        id="reason"
                        value={rejection.data.reason}
                        onChange={(event) =>
                            rejection.setData('reason', event.target.value)
                        }
                        maxLength={255}
                        required
                    />
                </Field>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={approval.processing || rejection.processing}
                >
                    Rechazar
                </Button>
            </form>
        </div>
    );
}

PaymentRequestShow.layout = (props: { request: PaymentRequestDetail }) => ({
    breadcrumbs: [
        { title: 'Abonos', href: payments() },
        { title: 'Solicitudes de pago', href: index() },
        { title: props.request.unit, href: show(props.request.id) },
    ],
});
