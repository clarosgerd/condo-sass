import { Head, Link, router, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { cancel, simulate } from '@/routes/condominium/payments';
import type { Option, PaymentIntent } from '@/types';

/** W1 (PAY-02): el QR de un cobro, hasta que entra el pago. V2: con los botones del simulador. */
export default function IntentShow({
    intent,
    scenarios,
}: {
    intent: PaymentIntent;
    scenarios: Option[];
}) {
    const { tenant } = useTenant();
    const [busy, setBusy] = useState(false);
    const waiting = intent.status === 'created' || intent.status === 'pending';
    const received = formatMoney(intent.paid_amount ?? 0, intent.currency);
    const { start, stop } = usePoll(
        5000,
        { only: ['intent'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (waiting) {
            start();
        } else {
            stop();
        }

        return stop;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [waiting]);

    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    return (
        <>
            <Head title="Pago por QR" />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title={intent.title}
                    description={formatMoney(intent.amount, intent.currency)}
                />

                <div
                    aria-live="polite"
                    className="space-y-4 rounded-lg border p-4 text-sm"
                >
                    <Badge
                        variant={
                            intent.status === 'paid' ? 'default' : 'secondary'
                        }
                    >
                        {intent.status_label}
                    </Badge>

                    {waiting && intent.qr_image && (
                        <div className="flex flex-col items-center gap-4 sm:flex-row sm:items-start">
                            <div className="w-full max-w-60 space-y-2 text-center">
                                <img
                                    src={intent.qr_image}
                                    alt={
                                        intent.simulated
                                            ? 'QR simulado, no pagar'
                                            : 'QR para pagar'
                                    }
                                    className="w-full rounded-lg border bg-white p-2"
                                />
                                {intent.simulated && (
                                    <p className="font-semibold text-destructive">
                                        SIMULADO, no pagar
                                    </p>
                                )}
                            </div>
                            <div className="space-y-3">
                                <ol className="list-decimal space-y-1 pl-5">
                                    <li>
                                        Escaneá el QR con la app de tu banco, o
                                        descargalo y abrilo desde ahí.
                                    </li>
                                    <li>
                                        Revisá que el monto sea{' '}
                                        {formatMoney(
                                            intent.amount,
                                            intent.currency,
                                        )}
                                        .
                                    </li>
                                    <li>
                                        Confirmá. El pago se registra solo: no
                                        hace falta subir el comprobante.
                                    </li>
                                </ol>
                                <p className="text-muted-foreground">
                                    Vale hasta el{' '}
                                    {formatDateTime(
                                        intent.expires_at,
                                        tenant?.timezone,
                                    )}
                                    . Esta pantalla se actualiza sola.
                                </p>
                                <Button asChild variant="outline" size="sm">
                                    <a
                                        href={intent.qr_image}
                                        download={`qr-${intent.reference}.png`}
                                    >
                                        Descargar QR
                                    </a>
                                </Button>
                            </div>
                        </div>
                    )}
                    {waiting && !intent.qr_image && (
                        <p>
                            El QR venció. Si ya pagaste, esperá unos minutos: el
                            pago puede tardar en aparecer.
                        </p>
                    )}
                    {intent.status === 'paid' && (
                        <p>
                            Recibimos tu pago
                            {intent.paid_at &&
                                ` el ${formatDateTime(intent.paid_at, tenant?.timezone)}`}
                            . Ya está registrado.
                        </p>
                    )}
                    {intent.status === 'mismatch' &&
                        intent.resolution === null && (
                            <p>
                                Recibimos {received}, pero la administración
                                tiene que revisarlo. Motivo:{' '}
                                {intent.review_label}. No pagues de nuevo.
                            </p>
                        )}
                    {intent.resolution === 'applied' && (
                        <p>
                            La administración revisó tu pago de {received} y ya
                            está registrado.
                        </p>
                    )}
                    {intent.resolution === 'refund' && (
                        <p>
                            La administración te va a devolver {received}.
                            Motivo: {intent.resolution_note}
                        </p>
                    )}
                    {intent.resolution === 'refunded' && (
                        <p>
                            La administración te devolvió {received}
                            {intent.refunded_on &&
                                ` el ${formatDate(intent.refunded_on)}`}
                            {intent.refund_reference &&
                                ` (ref. ${intent.refund_reference})`}
                            .
                        </p>
                    )}
                    {intent.status === 'expired' && (
                        <p>
                            El QR venció y ya no sirve. Generá otro para pagar.
                        </p>
                    )}
                    {intent.status === 'cancelled' && (
                        <p>Este QR se canceló. No lo uses para pagar.</p>
                    )}
                </div>

                <div className="flex flex-wrap gap-3">
                    {intent.receipt_url && (
                        <Button asChild>
                            <a
                                href={intent.receipt_url}
                                target="_blank"
                                rel="noopener"
                            >
                                Ver recibo
                            </a>
                        </Button>
                    )}
                    <Button asChild variant="outline">
                        <Link href={intent.back_url}>Volver</Link>
                    </Button>
                    {waiting && (
                        <Button
                            variant="ghost"
                            disabled={busy}
                            onClick={() =>
                                router.delete(cancel(intent.id).url, options)
                            }
                        >
                            Cancelar este QR
                        </Button>
                    )}
                </div>

                {waiting && scenarios.length > 0 && (
                    <section className="space-y-3 rounded-lg border border-dashed p-4">
                        <Heading
                            variant="small"
                            title="Simulador"
                            description="Es un pago de prueba: no mueve dinero. Elegí qué pasa en el banco."
                        />
                        <div className="flex flex-wrap gap-2">
                            {scenarios.map((scenario) => (
                                <Button
                                    key={scenario.value}
                                    variant="outline"
                                    size="sm"
                                    disabled={busy}
                                    onClick={() =>
                                        router.post(
                                            simulate(intent.id).url,
                                            { scenario: scenario.value },
                                            options,
                                        )
                                    }
                                >
                                    {scenario.label}
                                </Button>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

IntentShow.layout = {
    breadcrumbs: [{ title: 'Pago por QR', href: '#' }],
};
