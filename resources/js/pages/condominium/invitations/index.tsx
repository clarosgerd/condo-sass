import { Form, Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InvitationController from '@/actions/App/Modules/Tenancy/Http/Controllers/InvitationController';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate } from '@/lib/format';
import { destroy, index, resend } from '@/routes/condominium/invitations';
import type { Option } from '@/types';

type Role = Option & { resident: boolean };

type Invitation = {
    id: number;
    email: string;
    role: string;
    role_label: string;
    unit: string | null;
    status: 'pending' | 'accepted' | 'expired';
    expires_at: string;
    accepted_at: string | null;
    invited_by: string | null;
};

const statusBadge: Record<
    Invitation['status'],
    { label: string; variant: 'secondary' | 'outline' | 'destructive' }
> = {
    pending: { label: 'Pendiente', variant: 'secondary' },
    accepted: { label: 'Aceptada', variant: 'outline' },
    expired: { label: 'Vencida', variant: 'destructive' },
};

export default function InvitationsIndex({
    invitations,
    roles,
    units,
}: {
    invitations: Invitation[];
    roles: Role[];
    units: Option[];
}) {
    const { UnitLabel, timezone } = useTenant();
    const { flash } = usePage();
    const [role, setRole] = useState(roles[0]?.value ?? '');
    const [copied, setCopied] = useState(false);
    const needsUnit = roles.find((r) => r.value === role)?.resident ?? false;

    const copy = async (link: string) => {
        await navigator.clipboard.writeText(link);
        setCopied(true);
    };

    return (
        <>
            <Head title="Invitaciones" />

            <div className="max-w-4xl space-y-10 p-4">
                <section className="space-y-6">
                    <Heading
                        title="Invitaciones"
                        description="Invitá a personal y residentes. El enlace vence en 7 días; también podés compartirlo por WhatsApp."
                    />

                    {flash.invitationLink && (
                        <div className="space-y-2 rounded-lg border border-green-600/40 bg-green-50 p-4 text-sm dark:bg-green-950/30">
                            <p className="font-medium">
                                Enlace de la invitación (se muestra solo esta
                                vez):
                            </p>
                            <div className="flex gap-2">
                                <Input
                                    value={flash.invitationLink}
                                    readOnly
                                    onFocus={(e) => e.currentTarget.select()}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        copy(flash.invitationLink ?? '')
                                    }
                                >
                                    {copied ? 'Copiado' : 'Copiar'}
                                </Button>
                            </div>
                        </div>
                    )}

                    <Form
                        {...InvitationController.store.form()}
                        resetOnSuccess={['email']}
                        onSuccess={() => setCopied(false)}
                        className="grid gap-4 rounded-lg border p-4 sm:grid-cols-[2fr_1fr_1fr_auto] sm:items-end"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Field
                                    id="email"
                                    label="Correo"
                                    error={errors.email}
                                >
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        required
                                    />
                                </Field>
                                <Field
                                    id="role"
                                    label="Rol"
                                    error={errors.role}
                                >
                                    <NativeSelect
                                        id="role"
                                        name="role"
                                        value={role}
                                        onChange={(e) =>
                                            setRole(e.target.value)
                                        }
                                    >
                                        {roles.map((r) => (
                                            <option
                                                key={r.value}
                                                value={r.value}
                                            >
                                                {r.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <Field
                                    id="unit_id"
                                    label={UnitLabel}
                                    error={errors.unit_id}
                                >
                                    <NativeSelect
                                        id="unit_id"
                                        name="unit_id"
                                        disabled={!needsUnit}
                                        defaultValue=""
                                    >
                                        <option value="">
                                            {needsUnit
                                                ? 'Elegí…'
                                                : 'No corresponde'}
                                        </option>
                                        {needsUnit &&
                                            units.map((unit) => (
                                                <option
                                                    key={unit.value}
                                                    value={unit.value}
                                                >
                                                    {unit.label}
                                                </option>
                                            ))}
                                    </NativeSelect>
                                </Field>
                                <Button disabled={processing}>Invitar</Button>
                            </>
                        )}
                    </Form>
                </section>

                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title="Enviadas"
                        description="Las últimas 100."
                    />

                    {invitations.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no invitaste a nadie.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Correo
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Rol
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            {UnitLabel}
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Estado
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Fecha
                                        </th>
                                        <th className="px-4 py-2" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {invitations.map((invitation) => (
                                        <tr
                                            key={invitation.id}
                                            className="border-t"
                                        >
                                            <td className="px-4 py-2">
                                                {invitation.email}
                                            </td>
                                            <td className="px-4 py-2">
                                                {invitation.role_label}
                                            </td>
                                            <td className="px-4 py-2">
                                                {invitation.unit ?? '—'}
                                            </td>
                                            <td className="px-4 py-2">
                                                <Badge
                                                    variant={
                                                        statusBadge[
                                                            invitation.status
                                                        ].variant
                                                    }
                                                >
                                                    {
                                                        statusBadge[
                                                            invitation.status
                                                        ].label
                                                    }
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-2 text-muted-foreground">
                                                {invitation.accepted_at
                                                    ? `Aceptada el ${formatDate(invitation.accepted_at, timezone)}`
                                                    : `Vence el ${formatDate(invitation.expires_at, timezone)}`}
                                            </td>
                                            <td className="px-4 py-2 text-right whitespace-nowrap">
                                                {invitation.status !==
                                                    'accepted' && (
                                                    <>
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() => {
                                                                setCopied(
                                                                    false,
                                                                );
                                                                router.post(
                                                                    resend(
                                                                        invitation.id,
                                                                    ).url,
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                );
                                                            }}
                                                        >
                                                            Reenviar
                                                        </Button>
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() => {
                                                                if (
                                                                    confirm(
                                                                        `¿Revocar la invitación a ${invitation.email}?`,
                                                                    )
                                                                ) {
                                                                    router.delete(
                                                                        destroy(
                                                                            invitation.id,
                                                                        ).url,
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    );
                                                                }
                                                            }}
                                                        >
                                                            Revocar
                                                        </Button>
                                                    </>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

InvitationsIndex.layout = {
    breadcrumbs: [{ title: 'Invitaciones', href: index() }],
};
