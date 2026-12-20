import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { activate, edit, reject } from '@/routes/platform/organizations';
import { index } from '@/routes/platform/signups';
import { show } from '@/routes/platform/subscriptions';

type SignupRequest = {
    id: number;
    name: string;
    plan: string | null;
    monthly_price: string | null;
    manager: { name: string; email: string } | null;
    phone: string | null;
    tax_id: string | null;
    requested_on: string | null;
    due_date: string | null;
    overdue: boolean;
    paid: string;
    paid_minor: number;
    reviews: number;
    rejected_on: string | null;
    rejected_by: string | null;
    expired: boolean;
    reject_reason: string | null;
};

/** X4: las administradoras que se registraron solas y esperan el alta. */
export default function SignupsIndex({
    rejected,
    counts,
    requests,
}: {
    rejected: boolean;
    counts: { pending: number; rejected: number };
    requests: SignupRequest[];
}) {
    return (
        <>
            <Head title="Solicitudes" />

            <div className="max-w-4xl space-y-6 p-4">
                <Heading
                    title="Solicitudes"
                    description="Administradoras que se registraron solas. Revisá el pago y dales el alta, o rechazalas con un motivo. Las que no pagan en 7 días vencen solas."
                />

                <div className="flex flex-wrap gap-2">
                    <Button
                        asChild
                        variant={rejected ? 'outline' : 'default'}
                        size="sm"
                    >
                        <Link href={index()}>
                            En revisión ({counts.pending})
                        </Link>
                    </Button>
                    <Button
                        asChild
                        variant={rejected ? 'default' : 'outline'}
                        size="sm"
                    >
                        <Link href={index({ query: { estado: 'rechazadas' } })}>
                            Rechazadas ({counts.rejected})
                        </Link>
                    </Button>
                </div>

                {requests.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {rejected
                            ? 'No hay solicitudes rechazadas.'
                            : 'No hay solicitudes por revisar.'}
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border text-sm">
                        {requests.map((request) => (
                            <li
                                key={request.id}
                                className="space-y-3 p-4"
                                data-signup={request.id}
                            >
                                <Summary request={request} />
                                {rejected ? (
                                    <Rejection request={request} />
                                ) : (
                                    <Decision request={request} />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

function Summary({ request }: { request: SignupRequest }) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-2">
            <div className="min-w-0 space-y-1">
                <Link
                    href={edit(request.id)}
                    className="font-medium hover:underline"
                >
                    {request.name}
                </Link>
                <p className="text-muted-foreground">
                    {request.plan ?? 'Sin plan'}
                    {request.monthly_price && ` · ${request.monthly_price}`}
                    {request.tax_id && ` · NIT ${request.tax_id}`}
                </p>
                {request.manager && (
                    <p className="break-words">
                        {request.manager.name} · {request.manager.email}
                        {request.phone && ` · ${request.phone}`}
                    </p>
                )}
                <p className="text-muted-foreground">
                    {request.requested_on &&
                        `Pidió el alta el ${formatDate(request.requested_on)} · `}
                    Pagó{' '}
                    <Link
                        href={show(request.id)}
                        className="font-medium text-foreground hover:underline"
                    >
                        {request.paid}
                    </Link>
                </p>
                {request.reviews > 0 && (
                    <p className="text-destructive">
                        {request.reviews === 1
                            ? '1 pago por revisar en Facturación'
                            : `${request.reviews} pagos por revisar en Facturación`}
                    </p>
                )}
            </div>
            {request.due_date && request.rejected_on === null && (
                <Badge variant={request.overdue ? 'destructive' : 'outline'}>
                    {request.overdue
                        ? `Venció el ${formatDate(request.due_date)}`
                        : `Paga hasta el ${formatDate(request.due_date)}`}
                </Badge>
            )}
        </div>
    );
}

function Decision({ request }: { request: SignupRequest }) {
    const form = useForm({ reason: '' });

    const approve = () => {
        const question =
            request.paid_minor > 0
                ? `¿Dar el alta a ${request.name}? Le llega un correo.`
                : `${request.name} todavía no pagó. ¿Dar el alta igual?`;

        if (confirm(question)) {
            router.post(activate(request.id).url, {}, { preserveScroll: true });
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(reject(request.id).url, { preserveScroll: true });
    };

    return (
        <div className="flex flex-wrap items-end gap-3">
            <Button onClick={approve}>Dar el alta</Button>
            <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
                <Field
                    id={`reason-${request.id}`}
                    label="Motivo del rechazo"
                    error={form.errors.reason}
                >
                    <Input
                        id={`reason-${request.id}`}
                        value={form.data.reason}
                        maxLength={255}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                        required
                    />
                </Field>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={form.processing}
                >
                    Rechazar
                </Button>
            </form>
        </div>
    );
}

function Rejection({ request }: { request: SignupRequest }) {
    return (
        <div className="space-y-1">
            <p>
                {request.expired
                    ? `Venció sin pago el ${formatDate(request.rejected_on ?? '')}.`
                    : `Rechazada el ${formatDate(request.rejected_on ?? '')}${request.rejected_by ? ` por ${request.rejected_by}` : ''}.`}{' '}
                Motivo: {request.reject_reason}
            </p>
            {request.paid_minor > 0 && (
                <p className="text-destructive">
                    Pagó {request.paid}: devolvéselo por transferencia y anotá
                    el pago como anulado en Facturación.
                </p>
            )}
        </div>
    );
}

SignupsIndex.layout = {
    breadcrumbs: [{ title: 'Solicitudes', href: index() }],
};
