import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { chargeStatusVariant } from '@/components/billing/charges-tabs';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import {
    list,
    show,
    summary,
    voidMethod,
} from '@/routes/condominium/billing/charges';
import { show as batchShow } from '@/routes/condominium/billing/charges/batches';
import { show as paymentShow } from '@/routes/condominium/billing/payments';
import type { ChargeDetail, ChargeLedgerEntry, ChargePayment } from '@/types';

export default function ChargeShow({
    charge,
    entries,
    payments,
    can,
}: {
    charge: ChargeDetail;
    entries: ChargeLedgerEntry[];
    payments: ChargePayment[];
    can: { void: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const timezone = tenant?.timezone;

    return (
        <>
            <Head title={`Cargo ${charge.unit}`} />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={`${charge.unit} · ${charge.concept}`}
                        description={`${charge.account} ${charge.account_name} · ${monthLabel(charge.period)} · ${charge.individual ? 'cargo individual' : 'de la generación del mes'}`}
                    />
                    <Badge variant={chargeStatusVariant(charge.status)}>
                        {charge.status_label}
                    </Badge>
                </div>

                {charge.status === 'void' && (
                    <Alert>
                        <AlertDescription>
                            Anulado el{' '}
                            {formatDateTime(charge.voided_at, timezone)}
                            {charge.voided_by ? ` por ${charge.voided_by}` : ''}
                            : {charge.void_reason}. Su asiento se revirtió en el
                            libro.
                        </AlertDescription>
                    </Alert>
                )}

                <dl className="grid gap-4 text-sm sm:grid-cols-5">
                    <div>
                        <dt className="text-muted-foreground">Monto</dt>
                        <dd className="font-medium">
                            {formatMoney(charge.amount, currency)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Cobrado</dt>
                        <dd className="font-medium">
                            {formatMoney(charge.paid_amount, currency)}
                            {charge.status !== 'void' &&
                                charge.paid_amount < charge.amount && (
                                    <span className="font-normal text-muted-foreground">
                                        {' '}
                                        · falta{' '}
                                        {formatMoney(
                                            charge.amount - charge.paid_amount,
                                            currency,
                                        )}
                                    </span>
                                )}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Vence</dt>
                        <dd className="font-medium">
                            {formatDate(charge.due_date)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Creado</dt>
                        <dd>{formatDateTime(charge.created_at, timezone)}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Origen</dt>
                        <dd>
                            {charge.batch_id ? (
                                <Link
                                    href={batchShow(charge.batch_id)}
                                    className="hover:underline"
                                >
                                    Generación del período
                                </Link>
                            ) : (
                                'Cargo individual'
                            )}
                        </dd>
                    </div>
                </dl>

                {payments.length > 0 && (
                    <section className="space-y-3">
                        <Heading variant="small" title="Abonos que lo cubren" />
                        <ul className="divide-y rounded-lg border text-sm">
                            {payments.map((payment) => (
                                <li
                                    key={payment.id}
                                    className="flex justify-between px-4 py-2"
                                >
                                    <Link
                                        href={paymentShow(payment.payment_id)}
                                        className="hover:underline"
                                    >
                                        {payment.method_label} del{' '}
                                        {formatDate(payment.paid_on)}
                                    </Link>
                                    <span>
                                        {formatMoney(payment.amount, currency)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title="Asientos en el libro"
                        description="El libro no se edita: anular agrega un contra-asiento."
                    />
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Fecha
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
                                            {entry.direction_label}
                                            {entry.is_reversal &&
                                                ' (contra-asiento)'}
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

                {can.void && <VoidForm charge={charge} />}

                <Button variant="outline" asChild>
                    <Link href={list()}>Volver a los cargos</Link>
                </Button>
            </div>
        </>
    );
}

function VoidForm({ charge }: { charge: ChargeDetail }) {
    const form = useForm({ reason: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (confirm(`¿Anular el cargo de ${charge.unit}: ${charge.concept}?`)) {
            form.post(voidMethod(charge.id).url, { preserveScroll: true });
        }
    };

    return (
        <form onSubmit={submit} className="space-y-3 rounded-lg border p-4">
            <Heading
                variant="small"
                title="Anular el cargo"
                description="El cargo queda a la vista como anulado y su débito se revierte. Si es de la generación del mes, se puede volver a generar."
            />
            <Field id="reason" label="Motivo" error={form.errors.reason}>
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
            <Button
                type="submit"
                variant="destructive"
                disabled={form.processing}
            >
                Anular cargo
            </Button>
        </form>
    );
}

ChargeShow.layout = (props: { charge: ChargeDetail }) => ({
    breadcrumbs: [
        { title: 'Cargos', href: summary() },
        { title: 'Todos los cargos', href: list() },
        { title: props.charge.unit, href: show(props.charge.id) },
    ],
});
