import { Link, router, useForm } from '@inertiajs/react';
import { IdCard, Printer } from 'lucide-react';
import type { FormEvent } from 'react';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { update as updateAccount } from '@/routes/organization/staff/account';
import {
    show as showCredential,
    store as storeCredential,
} from '@/routes/organization/staff/credential';

/**
 * PE3: la credencial con QR que escanea portería (PER-05) y la cuenta con la que la persona marca su
 * propia asistencia (PER-06).
 */
export function MemberCredential({
    memberKey,
    credential,
    account,
    active,
}: {
    memberKey: [number, number];
    credential: { issued_at: string | null };
    account: { email: string | null } | null;
    active: boolean;
}) {
    const form = useForm({ email: account?.email ?? '' });

    const issue = () => {
        if (
            credential.issued_at === null ||
            confirm(
                '¿Renovar la credencial? La impresa deja de servir en portería.',
            )
        ) {
            router.post(
                storeCredential(memberKey).url,
                {},
                { preserveScroll: true },
            );
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(updateAccount(memberKey).url, { preserveScroll: true });
    };

    const unlink = () => {
        if (
            confirm('¿Desvincular la cuenta? Ya no podrá marcar su asistencia.')
        ) {
            router.put(
                updateAccount(memberKey).url,
                { email: null },
                {
                    preserveScroll: true,
                    onSuccess: () => form.setData('email', ''),
                },
            );
        }
    };

    return (
        <section className="space-y-3" data-credential>
            <h2 className="font-medium">Asistencia</h2>
            <div className="grid items-start gap-4 rounded-lg border p-4 text-sm md:grid-cols-2">
                <div className="space-y-3">
                    <p className="font-medium">Credencial con QR</p>
                    <p className="text-muted-foreground">
                        {credential.issued_at
                            ? `Emitida el ${formatDate(credential.issued_at)}. Portería la escanea para marcar entrada y salida.`
                            : 'Todavía no tiene. Portería la escanea para marcar entrada y salida.'}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {credential.issued_at && (
                            <Button variant="outline" asChild>
                                <Link href={showCredential(memberKey)}>
                                    <Printer />
                                    Ver e imprimir
                                </Link>
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant={credential.issued_at ? 'ghost' : 'default'}
                            onClick={issue}
                            disabled={!active}
                        >
                            <IdCard />
                            {credential.issued_at
                                ? 'Renovar'
                                : 'Generar credencial'}
                        </Button>
                    </div>
                </div>
                <form
                    onSubmit={submit}
                    className="space-y-3"
                    data-form="account"
                >
                    <Field
                        id="account-email"
                        label="Cuenta para marcar su asistencia"
                        hint="El correo con el que la persona entra al sistema. Marca escaneando el QR del condominio."
                        error={form.errors.email}
                    >
                        <Input
                            id="account-email"
                            type="email"
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                            placeholder="correo@ejemplo.com"
                        />
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            disabled={form.processing || !active}
                        >
                            {account ? 'Cambiar' : 'Vincular'}
                        </Button>
                        {account && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={unlink}
                            >
                                Desvincular
                            </Button>
                        )}
                    </div>
                </form>
            </div>
        </section>
    );
}
