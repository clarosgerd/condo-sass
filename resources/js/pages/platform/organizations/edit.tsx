import { Form, Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import OrganizationController from '@/actions/App/Modules/Tenancy/Http/Controllers/Platform/OrganizationController';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { OrganizationFields } from '@/components/tenancy/organization-fields';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    create as createCondominium,
    edit as editCondominium,
} from '@/routes/platform/condominiums';
import {
    activate,
    edit,
    index,
    suspend,
} from '@/routes/platform/organizations';
import { destroy, store } from '@/routes/platform/organizations/managers';
import { index as signups } from '@/routes/platform/signups';
import { formatDate, formatNumber } from '@/lib/format';
import type { Organization, PlanOption, PlanUsage } from '@/types';

type Manager = { id: number; name: string; email: string };

type CondominiumRow = {
    id: number;
    name: string;
    currency: string;
    timezone: string;
};

export default function OrganizationsEdit({
    organization,
    next_plan,
    managers,
    condominiums,
    plans,
    usage,
}: {
    organization: Organization;
    next_plan: { name: string; from: string | null } | null;
    managers: Manager[];
    condominiums: CondominiumRow[];
    plans: PlanOption[];
    usage: PlanUsage;
}) {
    const suspended = organization.status === 'suspended';
    // X3: se registró sola y espera el alta.
    const pending = organization.status === 'pending';
    // X4: una solicitud rechazada no se activa.
    const rejected = organization.status === 'rejected';

    const toggleStatus = () => {
        if (
            !suspended &&
            !pending &&
            !confirm(
                'Sus usuarios dejan de entrar a todos sus condominios. ¿Suspender?',
            )
        ) {
            return;
        }

        router.post(
            suspended || pending
                ? activate(organization.id).url
                : suspend(organization.id).url,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title={organization.name} />

            <div className="max-w-3xl space-y-10 p-4">
                <section className="space-y-6">
                    <div className="flex items-start justify-between gap-4">
                        <Heading
                            title={organization.name}
                            description={[
                                'Datos de la administradora.',
                                organization.phone &&
                                    `Teléfono ${organization.phone}`,
                                organization.tax_id &&
                                    `NIT ${organization.tax_id}`,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        />
                        <OrganizationStatusBadge status={organization.status} />
                    </div>

                    {next_plan && (
                        <p className="rounded-lg border p-3 text-sm">
                            Pidió pasar a <strong>{next_plan.name}</strong>{' '}
                            desde el {formatDate(next_plan.from ?? '')}. Si
                            cambiás el plan acá, rige ya y reemplaza el pedido.
                        </p>
                    )}

                    <Form
                        {...OrganizationController.update.form(organization.id)}
                        options={{ preserveScroll: true }}
                        className="space-y-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <OrganizationFields
                                    organization={organization}
                                    plans={plans}
                                    errors={errors}
                                />
                                <Button disabled={processing}>Guardar</Button>
                            </>
                        )}
                    </Form>
                </section>

                <section className="space-y-2">
                    <Heading
                        variant="small"
                        title="Uso del plan"
                        description="Viviendas activas de tipo vivienda o comercial, en todos sus condominios."
                    />
                    <p
                        className={
                            usage.exceeds_plan
                                ? 'text-sm font-medium text-red-600 dark:text-red-400'
                                : 'text-sm'
                        }
                    >
                        {formatNumber(usage.units_count)}
                        {usage.max_units === null
                            ? organization.plan === null
                                ? ' viviendas · sin plan'
                                : ' viviendas · el plan no tiene tope'
                            : ` de ${formatNumber(usage.max_units)} viviendas`}
                        {usage.exceeds_plan && ' · excede el plan'}
                    </p>
                </section>

                <section className="space-y-4">
                    <div className="flex items-start justify-between gap-4">
                        <Heading
                            variant="small"
                            title="Condominios"
                            description="Los que administra esta empresa."
                        />
                        <Button variant="outline" asChild>
                            <Link href={createCondominium(organization.id)}>
                                Nuevo condominio
                            </Link>
                        </Button>
                    </div>

                    {condominiums.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no tiene condominios.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {condominiums.map((condominium) => (
                                <li
                                    key={condominium.id}
                                    className="flex items-center justify-between px-4 py-2 text-sm"
                                >
                                    <Link
                                        href={editCondominium(condominium.id)}
                                        className="font-medium hover:underline"
                                    >
                                        {condominium.name}
                                    </Link>
                                    <span className="text-muted-foreground">
                                        {condominium.currency} ·{' '}
                                        {condominium.timezone}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <Managers
                    organizationId={organization.id}
                    managers={managers}
                />

                {rejected ? (
                    <section className="space-y-2 rounded-lg border p-4 text-sm">
                        <Heading
                            variant="small"
                            title="Solicitud rechazada"
                            description="Una solicitud rechazada no se activa: si vuelve, se registra de nuevo."
                        />
                        <p>Motivo: {organization.reject_reason}</p>
                    </section>
                ) : (
                    <section className="space-y-4 rounded-lg border p-4">
                        <Heading
                            variant="small"
                            title={
                                pending
                                    ? 'Dar el alta'
                                    : suspended
                                      ? 'Reactivar'
                                      : 'Suspender'
                            }
                            description={
                                pending
                                    ? 'Se registró sola. Revisá su pago en Facturación antes de darle el alta: le llega un correo.'
                                    : suspended
                                      ? 'Sus usuarios vuelven a entrar a sus condominios.'
                                      : 'Sus usuarios dejan de entrar a sus condominios. Los datos se conservan.'
                            }
                        />
                        <Button
                            variant={
                                suspended || pending ? 'default' : 'destructive'
                            }
                            onClick={toggleStatus}
                        >
                            {pending
                                ? 'Dar el alta'
                                : suspended
                                  ? 'Reactivar administradora'
                                  : 'Suspender administradora'}
                        </Button>
                        {pending && (
                            <p className="text-sm text-muted-foreground">
                                Para rechazarla, andá a{' '}
                                <Link
                                    href={signups()}
                                    className="underline underline-offset-4"
                                >
                                    Solicitudes
                                </Link>
                                .
                            </p>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

/** X1: quién responde por la administradora ante la plataforma. */
function Managers({
    organizationId,
    managers,
}: {
    organizationId: number;
    managers: Manager[];
}) {
    const form = useForm({ email: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store(organizationId).url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <section className="space-y-4">
            <Heading
                variant="small"
                title="Responsables"
                description="Ven el plan de la administradora y lo pagan. No les da acceso a los condominios."
            />
            {managers.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {managers.map((manager) => (
                        <li
                            key={manager.id}
                            className="flex items-center justify-between gap-4 px-4 py-2 text-sm"
                        >
                            <span className="min-w-0 break-words">
                                <span className="font-medium">
                                    {manager.name}
                                </span>
                                <span className="block text-muted-foreground">
                                    {manager.email}
                                </span>
                            </span>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    if (
                                        confirm(
                                            `¿Quitar a ${manager.name} como responsable?`,
                                        )
                                    ) {
                                        router.delete(
                                            destroy({
                                                organization: organizationId,
                                                manager: manager.id,
                                            }).url,
                                            { preserveScroll: true },
                                        );
                                    }
                                }}
                            >
                                Quitar
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <form
                onSubmit={submit}
                className="flex flex-wrap items-end gap-3"
                data-form="manager"
            >
                <Field
                    id="manager_email"
                    label="Correo de una persona con cuenta"
                    error={form.errors.email}
                >
                    <Input
                        id="manager_email"
                        type="email"
                        className="w-72"
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                        required
                    />
                </Field>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={form.processing}
                >
                    Agregar responsable
                </Button>
            </form>
        </section>
    );
}

OrganizationsEdit.layout = (props: { organization: Organization }) => ({
    breadcrumbs: [
        { title: 'Administradoras', href: index() },
        { title: props.organization.name, href: edit(props.organization.id) },
    ],
});
