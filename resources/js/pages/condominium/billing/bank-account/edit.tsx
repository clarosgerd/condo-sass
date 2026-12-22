import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { CollectionQrForm } from '@/components/billing/collection-qr-form';
import { PaymentsTabs } from '@/components/billing/payments-tabs';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { edit, update } from '@/routes/condominium/billing/bank-account';
import { index as payments } from '@/routes/condominium/billing/payments';
import { edit as paymentAccount } from '@/routes/condominium/payment-account';
import type { BankAccount, CollectionQr } from '@/types';

type Fields = { [K in keyof BankAccount]: string };

export default function BankAccountEdit({
    account,
    qr,
    qr_max_kb,
    today,
    pending_requests,
}: {
    account: BankAccount | null;
    qr: CollectionQr | null;
    qr_max_kb: number;
    today: string;
    pending_requests: number;
}) {
    const form = useForm<Fields>({
        bank_name: account?.bank_name ?? '',
        account_type: account?.account_type ?? '',
        account_number: account?.account_number ?? '',
        holder_name: account?.holder_name ?? '',
        holder_document: account?.holder_document ?? '',
        instructions: account?.instructions ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(update().url, { preserveScroll: true });
    };

    const input = (
        key: keyof Fields,
        label: string,
        maxLength: number,
        options: { required?: boolean; hint?: string } = {},
    ) => (
        <Field
            id={key}
            label={label}
            hint={options.hint}
            error={form.errors[key]}
        >
            <Input
                id={key}
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
                maxLength={maxLength}
                required={options.required}
            />
        </Field>
    );

    return (
        <>
            <Head title="Cuenta bancaria" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Abonos"
                    description="La cuenta donde los residentes transfieren o depositan. La ven en “Mis pagos”, junto al formulario para avisar que pagaron."
                />

                <PaymentsTabs
                    active="bank"
                    pending={pending_requests}
                    canManageBank
                />

                <form onSubmit={submit} className="max-w-3xl space-y-6">
                    {account === null && (
                        <p className="text-sm text-muted-foreground">
                            Todavía no cargaste la cuenta: los residentes ven un
                            aviso en su lugar.
                        </p>
                    )}
                    <div className="grid gap-6 sm:grid-cols-2">
                        {input('bank_name', 'Banco', 100, { required: true })}
                        {input('account_type', 'Tipo de cuenta', 50, {
                            hint: 'Por ejemplo, caja de ahorro en bolivianos.',
                        })}
                        {input('account_number', 'Número de cuenta', 50, {
                            required: true,
                        })}
                        {input('holder_name', 'Titular', 150, {
                            required: true,
                        })}
                        {input('holder_document', 'NIT o CI del titular', 30)}
                        {input('instructions', 'Indicaciones', 500, {
                            hint: 'Por ejemplo, “poné la unidad en la glosa”.',
                        })}
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Guardar cuenta
                    </Button>
                </form>

                <section className="max-w-3xl space-y-2 rounded-lg border p-4 text-sm">
                    <Heading
                        variant="small"
                        title="QR automático (SIP)"
                        description="Con una cuenta SIP, cada residente paga con un QR por el monto exacto y el abono se registra solo."
                    />
                    <Link
                        href={paymentAccount()}
                        className="underline underline-offset-4"
                    >
                        Configurar el QR automático
                    </Link>
                </section>

                {account !== null && (
                    <CollectionQrForm
                        key={qr?.url ?? 'sin-qr'}
                        qr={qr}
                        maxKb={qr_max_kb}
                        today={today}
                    />
                )}
            </div>
        </>
    );
}

BankAccountEdit.layout = {
    breadcrumbs: [
        { title: 'Abonos', href: payments() },
        { title: 'Cuenta bancaria', href: edit() },
    ],
};
