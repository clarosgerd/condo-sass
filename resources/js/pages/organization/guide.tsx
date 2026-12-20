import { Head, Link, router } from '@inertiajs/react';
import { CircleCheck, Circle } from 'lucide-react';
import type { ReactNode } from 'react';
import Heading from '@/components/heading';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { Button } from '@/components/ui/button';
import { formatNumber } from '@/lib/format';
import { show as planShow, guide } from '@/routes/organization';
import { create as createCondominium } from '@/routes/organization/condominiums';
import { switchMethod } from '@/routes/condominium';
import type { OrganizationStatus } from '@/types';

type CondominiumRow = {
    id: number;
    name: string;
    units: number;
    members: number;
    invitations: number;
};

/** X5: el manual de la administradora nueva. Cada paso se marca con lo que ya cargó. */
export default function OrganizationGuide({
    organization,
    can_create,
    condominiums,
}: {
    organization: { id: number; name: string; status: OrganizationStatus };
    can_create: boolean;
    condominiums: CondominiumRow[];
}) {
    const hasCondominium = condominiums.length > 0;
    const hasUnits = condominiums.some((row) => row.units > 0);
    const hasPeople = condominiums.some(
        (row) => row.members > 1 || row.invitations > 0,
    );

    const enter = (id: number) =>
        router.post(switchMethod(id).url, {}, { preserveScroll: true });

    return (
        <>
            <Head title="Primeros pasos" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Primeros pasos"
                    description={`Lo que hace falta para que ${organization.name} empiece a cobrar. Se hace una vez por condominio.`}
                />

                {!can_create && (
                    <div className="space-y-2 rounded-lg border p-4 text-sm">
                        <OrganizationStatusBadge status={organization.status} />
                        <p>
                            Podés crear condominios cuando la administradora
                            esté activa.{' '}
                            <Link
                                href={planShow(organization.id)}
                                className="underline underline-offset-4"
                            >
                                Ver el plan y los pagos
                            </Link>
                            .
                        </p>
                    </div>
                )}

                <ol className="space-y-3">
                    <Step
                        number={1}
                        done={hasCondominium}
                        title="Creá tu condominio"
                    >
                        <p>
                            Con su nombre, la moneda y cómo le dicen a cada
                            vivienda (departamento, casa, lote). Quedás como su
                            administrador.
                        </p>
                        {can_create && (
                            <Button
                                asChild
                                size="sm"
                                variant={hasCondominium ? 'outline' : 'default'}
                            >
                                <Link href={createCondominium(organization.id)}>
                                    {hasCondominium
                                        ? 'Crear otro condominio'
                                        : 'Crear el condominio'}
                                </Link>
                            </Button>
                        )}
                        {hasCondominium && (
                            <ul className="divide-y rounded-lg border">
                                {condominiums.map((row) => (
                                    <li
                                        key={row.id}
                                        className="flex flex-wrap items-center justify-between gap-2 p-3"
                                    >
                                        <span>
                                            <span className="font-medium">
                                                {row.name}
                                            </span>
                                            <span className="block text-muted-foreground">
                                                {count(
                                                    row.units,
                                                    'vivienda',
                                                    'viviendas',
                                                )}{' '}
                                                ·{' '}
                                                {count(
                                                    row.members,
                                                    'persona',
                                                    'personas',
                                                )}
                                                {row.invitations > 0 &&
                                                    ` · ${count(row.invitations, 'invitación sin aceptar', 'invitaciones sin aceptar')}`}
                                            </span>
                                        </span>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => enter(row.id)}
                                        >
                                            Entrar
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Step>

                    <Step
                        number={2}
                        done={hasUnits}
                        title="Cargá las viviendas"
                    >
                        <p>
                            Entrá al condominio y andá a{' '}
                            <strong>Viviendas</strong> y tocá{' '}
                            <strong>Importar</strong>. Bajá la plantilla de
                            Excel, completá una fila por vivienda con su
                            propietario o inquilino y subila. Si una fila tiene
                            un error, te mostramos el motivo; las demás se
                            cargan igual.
                        </p>
                    </Step>

                    <Step number={3} title="Armá la cobranza">
                        <ul className="list-disc space-y-1 pl-5">
                            <li>
                                En <strong>Cuentas</strong>, las que cobrás:
                                expensas ya viene creada; sumá agua o fondo de
                                reserva si hace falta, con su día de
                                vencimiento.
                            </li>
                            <li>
                                En <strong>Tarifas</strong>, cuánto paga cada
                                vivienda por mes.
                            </li>
                            <li>
                                En <strong>Abonos</strong> ›{' '}
                                <strong>Cuenta bancaria</strong>, dónde te
                                pagan: la cuenta o el QR del condominio.
                            </li>
                            <li>
                                En <strong>Cargos</strong>, generá los cargos
                                del mes. Los residentes los ven en su portal.
                            </li>
                        </ul>
                    </Step>

                    <Step
                        number={4}
                        done={hasPeople}
                        title="Invitá a tu equipo y a los residentes"
                    >
                        <p>
                            En <strong>Invitaciones</strong> elegís el rol de
                            cada persona: directorio, contador, mantenimiento,
                            guardia, propietario o inquilino de una vivienda. Le
                            llega un correo para crear su contraseña. Los
                            residentes importados no reciben nada hasta que los
                            invitás.
                        </p>
                    </Step>

                    <Step number={5} title="Contale a la gente cómo entrar">
                        <p>
                            Cada residente entra con el correo de su invitación
                            y, desde el celular, ve sus cargos, paga y avisa sus
                            pagos. La guardia registra las visitas en{' '}
                            <strong>Portería</strong>.
                        </p>
                    </Step>
                </ol>
            </div>
        </>
    );
}

function count(value: number, one: string, many: string): string {
    return `${formatNumber(value)} ${value === 1 ? one : many}`;
}

function Step({
    number,
    title,
    done,
    children,
}: {
    number: number;
    title: string;
    done?: boolean;
    children: ReactNode;
}) {
    const Icon = done ? CircleCheck : Circle;

    return (
        <li
            className="flex gap-3 rounded-lg border p-4 text-sm"
            data-step={number}
            data-done={done ? 'true' : 'false'}
        >
            <Icon
                className={`mt-0.5 size-5 shrink-0 ${done ? 'text-primary' : 'text-muted-foreground'}`}
                aria-hidden
            />
            <div className="min-w-0 flex-1 space-y-3">
                <h2 className="font-medium">
                    {number}. {title}
                    {done && <span className="sr-only"> (hecho)</span>}
                </h2>
                {children}
            </div>
        </li>
    );
}

OrganizationGuide.layout = (props: { organization: { id: number } }) => ({
    breadcrumbs: [
        { title: 'Primeros pasos', href: guide(props.organization.id) },
    ],
});
