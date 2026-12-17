import { Head, Link } from '@inertiajs/react';
import { chargeStatusVariant } from '@/components/billing/charges-tabs';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { show as chargeShow } from '@/routes/condominium/billing/charges';
import {
    index,
    pdf,
    receipt,
    show,
} from '@/routes/condominium/billing/payments';
import type {
    PaymentAllocationRow,
    PaymentDetail,
    PaymentLedgerEntry,
} from '@/types';

export default function PaymentShow({
    payment,
    allocations,
    unit_credit,
    entries,
}: {
    payment: PaymentDetail;
    allocations: PaymentAllocationRow[];
    unit_credit: number;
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
                            Todavía no cubrió ningún cargo: todo quedó a favor.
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

                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title="Asientos en el libro"
                        description="Lo que cubre un cargo se acredita en su cuenta; lo que queda a favor, en EXPEN."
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

PaymentShow.layout = (props: { payment: PaymentDetail }) => ({
    breadcrumbs: [
        { title: 'Abonos', href: index() },
        {
            title: `Recibo ${props.payment.receipt_number}`,
            href: show(props.payment.id),
        },
    ],
});
