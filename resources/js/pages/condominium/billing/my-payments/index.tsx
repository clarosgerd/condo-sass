import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { requestStatusVariant } from '@/components/billing/payments-tabs';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import {
    index,
    pay,
    paymentPdf,
    pdf,
    receipt,
    statement,
    store,
} from '@/routes/condominium/billing/my-payments';
import { show as showIntent } from '@/routes/condominium/payments';
import type {
    BankAccount,
    CollectionQr,
    MyPaymentRequestRow,
    MyPaymentRow,
    MyUnit,
    OpenIntent,
    Option,
    Paginated,
} from '@/types';

type NumberOption = { value: number; label: string };

export default function MyPayments({
    bank_account,
    qr,
    automatic_qr,
    intents,
    my_units,
    payments,
    readings = [],
    units,
    methods,
    today,
    receipt_max_kb,
    requests,
}: {
    bank_account: BankAccount | null;
    qr: CollectionQr | null;
    automatic_qr: boolean;
    intents: OpenIntent[];
    my_units: MyUnit[];
    payments: MyPaymentRow[];
    readings?: MyReading[];
    units: NumberOption[];
    methods: Option[];
    today: string;
    receipt_max_kb: number;
    requests: Paginated<MyPaymentRequestRow>;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const timezone = tenant?.timezone;
    const form = useForm<{
        unit_id: string;
        method: string;
        amount: string;
        paid_on: string;
        reference: string;
        notes: string;
        receipt: File | null;
    }>({
        unit_id: units.length === 1 ? String(units[0].value) : '',
        method: qr ? 'qr' : (methods[0]?.value ?? 'transfer'),
        amount: '',
        paid_on: today,
        reference: '',
        notes: '',
        receipt: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <>
            <Head title="Mis pagos" />

            <div className="max-w-4xl space-y-8 p-4">
                <Heading
                    title="Mis pagos"
                    description={
                        automatic_qr
                            ? 'Pagá con QR y se registra solo, con su recibo. Si preferís transferir o depositar, avisá acá con el comprobante.'
                            : 'Pagá a la cuenta del condominio y avisá acá con el comprobante. La administración lo revisa y te llega un correo con el recibo o con el motivo si hay un problema.'
                    }
                />

                {intents.length > 0 && (
                    <section className="space-y-3">
                        <Heading
                            variant="small"
                            title="Pagos por QR en curso"
                        />
                        <ul className="divide-y rounded-lg border text-sm">
                            {intents.map((intent) => (
                                <li
                                    key={intent.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {intent.title} ·{' '}
                                            {formatMoney(
                                                intent.amount,
                                                currency,
                                            )}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {intent.status === 'pending'
                                                ? `Vale hasta el ${formatDateTime(intent.expires_at, timezone)}`
                                                : intent.status_label}
                                        </p>
                                    </div>
                                    <Link
                                        href={showIntent(intent.id)}
                                        className="font-medium hover:underline"
                                    >
                                        {intent.status === 'pending'
                                            ? 'Ver QR'
                                            : 'Ver'}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {my_units.length > 0 && (
                    <section className="space-y-3">
                        <Heading
                            variant="small"
                            title={
                                my_units.length === 1
                                    ? 'Mi unidad'
                                    : 'Mis unidades'
                            }
                            description="Lo que deben hoy. En el estado de cuenta están todos los cargos y abonos."
                        />
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {my_units.map((unit) => (
                                <li
                                    key={unit.id}
                                    className="space-y-2 rounded-lg border p-4 text-sm"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <p className="font-medium">
                                                {unit.code}
                                            </p>
                                            <p className="text-muted-foreground">
                                                {unit.type_label} ·{' '}
                                                {unit.relation_label}
                                            </p>
                                        </div>
                                        {unit.debt === 0 ? (
                                            <Badge variant="secondary">
                                                Al día
                                            </Badge>
                                        ) : unit.in_arrears ? (
                                            <Badge variant="destructive">
                                                En mora
                                            </Badge>
                                        ) : (
                                            <Badge variant="outline">
                                                Vigente
                                            </Badge>
                                        )}
                                    </div>
                                    <dl className="grid grid-cols-2 gap-2">
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Deuda
                                            </dt>
                                            <dd className="text-base font-semibold tabular-nums">
                                                {formatMoney(
                                                    unit.debt,
                                                    currency,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Vencido
                                            </dt>
                                            <dd className="text-base font-semibold tabular-nums">
                                                {formatMoney(
                                                    unit.overdue,
                                                    currency,
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
                                    {unit.balance < 0 && (
                                        <p className="text-muted-foreground">
                                            Saldo a favor:{' '}
                                            {formatMoney(
                                                -unit.balance,
                                                currency,
                                            )}
                                        </p>
                                    )}
                                    <div className="flex flex-wrap items-center gap-4">
                                        {automatic_qr && unit.debt > 0 && (
                                            <Button asChild size="sm">
                                                <Link href={pay(unit.id)}>
                                                    Pagar con QR
                                                </Link>
                                            </Button>
                                        )}
                                        <Link
                                            href={statement(unit.id)}
                                            className="inline-block font-medium hover:underline"
                                        >
                                            Ver estado de cuenta
                                        </Link>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {qr && (
                    <section className="flex flex-col items-center gap-4 rounded-lg border p-4 text-sm sm:flex-row sm:items-start">
                        <img
                            src={qr.url}
                            alt="QR para pagar al condominio"
                            className="w-full max-w-60 rounded-lg border bg-white p-2"
                        />
                        <div className="space-y-3">
                            <h2 className="font-medium">Pagar con QR</h2>
                            <ol className="list-decimal space-y-1 pl-5">
                                <li>
                                    Escaneá el QR con la app de tu banco, o
                                    descargalo y abrilo desde ahí.
                                </li>
                                <li>
                                    Revisá el titular y el monto antes de
                                    confirmar.
                                </li>
                                <li>
                                    Subí el comprobante más abajo, en “Avisar un
                                    pago”.
                                </li>
                            </ol>
                            {qr.expires_on && (
                                <p className="text-muted-foreground">
                                    Vale hasta el {formatDate(qr.expires_on)}.
                                </p>
                            )}
                            <Button asChild variant="outline" size="sm">
                                <a href={qr.url} download>
                                    Descargar QR
                                </a>
                            </Button>
                        </div>
                    </section>
                )}

                <section className="space-y-3 rounded-lg border p-4 text-sm">
                    <h2 className="font-medium">Cuenta del condominio</h2>
                    {bank_account === null ? (
                        <p className="text-muted-foreground">
                            La administración todavía no cargó la cuenta
                            bancaria. Consultale dónde pagar.
                        </p>
                    ) : (
                        <dl className="grid gap-3 sm:grid-cols-3">
                            <div>
                                <dt className="text-muted-foreground">Banco</dt>
                                <dd className="font-medium">
                                    {bank_account.bank_name}
                                    {bank_account.account_type && (
                                        <span className="block font-normal text-muted-foreground">
                                            {bank_account.account_type}
                                        </span>
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Número de cuenta
                                </dt>
                                <dd className="font-medium tabular-nums">
                                    {bank_account.account_number}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Titular
                                </dt>
                                <dd className="font-medium">
                                    {bank_account.holder_name}
                                    {bank_account.holder_document && (
                                        <span className="block font-normal text-muted-foreground">
                                            {bank_account.holder_document}
                                        </span>
                                    )}
                                </dd>
                            </div>
                            {bank_account.instructions && (
                                <p className="text-muted-foreground sm:col-span-3">
                                    {bank_account.instructions}
                                </p>
                            )}
                        </dl>
                    )}
                </section>

                <form onSubmit={submit} className="space-y-6">
                    <Heading
                        variant="small"
                        title="Avisar un pago"
                        description="Cubre los cargos más antiguos de la unidad cuando se aprueba."
                    />
                    <div className="grid gap-6 sm:grid-cols-3">
                        <Field
                            id="unit_id"
                            label="Unidad"
                            error={form.errors.unit_id}
                        >
                            <NativeSelect
                                id="unit_id"
                                value={form.data.unit_id}
                                onChange={(event) =>
                                    form.setData('unit_id', event.target.value)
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
                                required
                            >
                                {methods.map((method) => (
                                    <option
                                        key={method.value}
                                        value={method.value}
                                    >
                                        {method.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="amount"
                            label="Monto"
                            error={form.errors.amount}
                        >
                            <Input
                                id="amount"
                                inputMode="decimal"
                                placeholder="0.00"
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
                            label="Referencia"
                            hint="N.º de transacción o de boleta."
                            error={form.errors.reference}
                        >
                            <Input
                                id="reference"
                                value={form.data.reference}
                                onChange={(event) =>
                                    form.setData(
                                        'reference',
                                        event.target.value,
                                    )
                                }
                                maxLength={100}
                            />
                        </Field>
                        <Field
                            id="receipt"
                            label="Comprobante"
                            hint={`Foto o PDF, hasta ${Math.round(receipt_max_kb / 1024)} MB.`}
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
                    <Field id="notes" label="Notas" error={form.errors.notes}>
                        <Input
                            id="notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                            maxLength={500}
                        />
                    </Field>
                    <Button type="submit" disabled={form.processing}>
                        Avisar pago
                    </Button>
                </form>

                <section className="space-y-3">
                    <Heading variant="small" title="Lo que avisaste" />
                    {requests.data.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no avisaste ningún pago.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {requests.data.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap items-start justify-between gap-3 p-4"
                                >
                                    <div className="space-y-1">
                                        <p className="font-medium">
                                            {item.unit} ·{' '}
                                            {formatMoney(item.amount, currency)}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {item.method_label} del{' '}
                                            {formatDate(item.paid_on)}
                                            {item.reference
                                                ? ` · Ref. ${item.reference}`
                                                : ''}{' '}
                                            · avisado el{' '}
                                            {formatDateTime(
                                                item.created_at,
                                                timezone,
                                            )}
                                        </p>
                                        {item.status === 'rejected' && (
                                            <p className="text-destructive">
                                                Motivo: {item.rejection_reason}
                                            </p>
                                        )}
                                        <p className="flex gap-3">
                                            <a
                                                href={receipt(item.id).url}
                                                className="hover:underline"
                                            >
                                                {item.receipt_name}
                                            </a>
                                            {item.receipt_number && (
                                                <a
                                                    href={pdf(item.id).url}
                                                    target="_blank"
                                                    rel="noopener"
                                                    className="font-medium hover:underline"
                                                >
                                                    Recibo N.º{' '}
                                                    {item.receipt_number}
                                                </a>
                                            )}
                                        </p>
                                    </div>
                                    <Badge
                                        variant={requestStatusVariant(
                                            item.status,
                                        )}
                                    >
                                        {item.status_label}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title="Abonos registrados"
                        description="Los últimos pagos que registró la administración en tus unidades, con su recibo."
                    />
                    {payments.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no hay abonos en tus unidades.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {payments.map((payment) => (
                                <li
                                    key={payment.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {payment.unit} ·{' '}
                                            {formatMoney(
                                                payment.amount,
                                                currency,
                                            )}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {payment.method_label} del{' '}
                                            {formatDate(payment.paid_on)}
                                        </p>
                                    </div>
                                    <a
                                        href={paymentPdf(payment.id).url}
                                        target="_blank"
                                        rel="noopener"
                                        className="font-medium hover:underline"
                                    >
                                        Recibo N.º {payment.receipt_number}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {readings.length > 0 && (
                    <section className="space-y-3">
                        <Heading
                            variant="small"
                            title="Mis consumos"
                            description="Las lecturas de los medidores de tus unidades y lo que se cobró por cada una."
                        />
                        <ul className="divide-y rounded-lg border text-sm">
                            {readings.map((reading) => (
                                <li
                                    key={reading.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {reading.unit} · {reading.account}{' '}
                                            {monthLabel(reading.period)}
                                        </p>
                                        <p className="text-muted-foreground">
                                            De {reading.previous} a{' '}
                                            {reading.current}: consumiste{' '}
                                            {reading.consumption}
                                            {reading.measure
                                                ? ` ${reading.measure}`
                                                : ''}
                                        </p>
                                    </div>
                                    {reading.amount !== null && (
                                        <span className="font-medium">
                                            {formatMoney(
                                                reading.amount,
                                                currency,
                                            )}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

/** SP5: una lectura del medidor de una de sus unidades. */
type MyReading = {
    id: number;
    unit: string;
    account: string;
    period: string;
    previous: string;
    current: string;
    consumption: string;
    measure: string | null;
    amount: number | null;
};

MyPayments.layout = {
    breadcrumbs: [{ title: 'Mis pagos', href: index() }],
};
