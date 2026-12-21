import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';

type Account = {
    provider: 'sip' | 'simulated';
    provider_label: string;
    since: string | null;
    notice_user: string | null;
};

const FIELDS = [
    { key: 'username', label: 'Usuario', secret: false },
    { key: 'password', label: 'Contraseña', secret: true },
    { key: 'apikey', label: 'apikey', secret: true },
    { key: 'apikey_service', label: 'apikeyServicio', secret: true },
    { key: 'notice_user', label: 'Usuario del aviso', secret: false },
    { key: 'notice_password', label: 'Clave del aviso', secret: true },
] as const;

type FieldKey = (typeof FIELDS)[number]['key'];

/** Y2: la cuenta SIP del condominio o de la plataforma. */
export default function PaymentAccountPage({
    platform,
    sip_available,
    callback_url,
    account,
    urls,
}: {
    platform: boolean;
    sip_available: boolean;
    callback_url: string;
    account: Account | null;
    urls: { store: string; test: string; destroy: string };
}) {
    const testError = usePage().props.errors.test;
    const form = useForm<Record<FieldKey, string>>({
        username: '',
        password: '',
        apikey: '',
        apikey_service: '',
        notice_user: '',
        notice_password: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(urls.store, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <>
            <Head title="Cobro por QR" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Cobro por QR"
                    description={
                        platform
                            ? 'La cuenta SIP de la plataforma: con ella pagan su plan las administradoras.'
                            : 'La cuenta SIP del condominio: con ella los residentes pagan por QR y el abono se registra solo. El dinero va a la cuenta de estas credenciales.'
                    }
                />

                <section
                    className="space-y-3 rounded-lg border p-4 text-sm"
                    data-account
                >
                    {account === null ? (
                        <p>
                            No hay QR automático.{' '}
                            {platform
                                ? 'Las administradoras pagan por transferencia.'
                                : 'Los residentes pagan por transferencia o con el QR propio.'}
                        </p>
                    ) : (
                        <p>
                            <strong>{account.provider_label}</strong>
                            {account.since &&
                                ` desde el ${formatDate(account.since)}`}
                            {account.provider === 'simulated' &&
                                ': solo para pruebas, no mueve dinero'}
                            {account.notice_user &&
                                ` · aviso con el usuario ${account.notice_user}`}
                            .
                        </p>
                    )}
                    {testError && <AlertError errors={[testError]} />}
                    {account !== null && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        urls.test,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Probar la conexión
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                    if (
                                        confirm(
                                            '¿Desactivar el QR automático? Los QR que ya salieron se siguen consultando.',
                                        )
                                    ) {
                                        router.delete(urls.destroy, {
                                            preserveScroll: true,
                                        });
                                    }
                                }}
                            >
                                Desactivar
                            </Button>
                        </div>
                    )}
                </section>

                {sip_available ? (
                    <form onSubmit={submit} className="space-y-4">
                        <Heading
                            variant="small"
                            title={
                                account?.provider === 'sip'
                                    ? 'Cambiar las credenciales'
                                    : 'Conectar SIP'
                            }
                            description="Te las da MC4. Antes de guardarlas pedimos un token para comprobar que sirven; no se genera ningún cobro. No se vuelven a mostrar."
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            {FIELDS.map((field) => (
                                <Field
                                    key={field.key}
                                    id={field.key}
                                    label={field.label}
                                    error={form.errors[field.key]}
                                >
                                    <Input
                                        id={field.key}
                                        type={
                                            field.secret ? 'password' : 'text'
                                        }
                                        autoComplete="off"
                                        value={form.data[field.key]}
                                        maxLength={500}
                                        onChange={(event) =>
                                            form.setData(
                                                field.key,
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                </Field>
                            ))}
                        </div>
                        <p className="text-muted-foreground">
                            Dirección para el aviso de pago, para darle a MC4:{' '}
                            <code className="break-all">{callback_url}</code>
                        </p>
                        <Button type="submit" disabled={form.processing}>
                            Probar y guardar
                        </Button>
                    </form>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        SIP todavía no está habilitado en este servidor. Hace
                        falta configurar sus direcciones (SIP_AUTH_URL y
                        SIP_API_URL).
                    </p>
                )}
            </div>
        </>
    );
}
