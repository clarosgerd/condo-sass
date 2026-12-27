import { Head, Link, router, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import {
    create as addResident,
    destroy as removeResident,
    edit as editResident,
} from '@/routes/condominium/residents';
import { destroy, edit, index, show } from '@/routes/condominium/units';
import { formatDate, formatNumber } from '@/lib/format';
import type { Resident, Unit } from '@/types';

type Can = {
    update: boolean;
    delete: boolean;
    viewResidents: boolean;
    manageResidents: boolean;
};

export default function UnitsShow({
    unit,
    residents,
    can,
}: {
    unit: Unit;
    residents: Resident[];
    can: Can;
}) {
    const { UnitLabel } = useTenant();
    const { errors } = usePage().props as { errors: Record<string, string> };

    const remove = () => {
        if (
            confirm(
                `¿Borrar ${unit.code}? Solo se puede si no tiene residentes.`,
            )
        ) {
            router.delete(destroy(unit.id).url);
        }
    };

    const removeFromUnit = (resident: Resident) => {
        // Q2: sin la fecha de salida no se sabe hasta cuándo vivió ahí, y otro podría ver sus visitas.
        if (
            confirm(
                `¿Quitar a ${resident.name} de ${unit.code}?\n\nHacelo solo si se cargó por error. Si se mudó, cancelá y en «Editar» poné la fecha en «Hasta»: así quien llegue después no ve sus visitas.`,
            )
        ) {
            router.delete(
                removeResident({ unit: unit.id, resident: resident.id }).url,
                { preserveScroll: true },
            );
        }
    };

    const details: [string, string][] = [
        ['Tipo', unit.type_label],
        ['Bloque', unit.block ?? '—'],
        ['Piso', unit.floor ?? '—'],
        ['Alícuota', unit.aliquot ? `${formatNumber(unit.aliquot, 5)} %` : '—'],
        ['Superficie', unit.area_m2 ? `${formatNumber(unit.area_m2)} m²` : '—'],
    ];

    return (
        <>
            <Head title={unit.code} />

            <div className="max-w-4xl space-y-10 p-4">
                <section className="space-y-4">
                    <div className="flex items-start justify-between gap-4">
                        <Heading title={`${UnitLabel} ${unit.code}`} />
                        <div className="flex items-center gap-2">
                            {unit.is_active ? (
                                <Badge variant="secondary">Activa</Badge>
                            ) : (
                                <Badge variant="outline">Inactiva</Badge>
                            )}
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={edit(unit.id)}>Editar</Link>
                                </Button>
                            )}
                            {can.delete && (
                                <Button variant="destructive" onClick={remove}>
                                    Borrar
                                </Button>
                            )}
                        </div>
                    </div>
                    <InputError message={errors.unit} />

                    <dl className="grid gap-4 rounded-lg border p-4 text-sm sm:grid-cols-5">
                        {details.map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="font-medium">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </section>

                {can.viewResidents && (
                    <section className="space-y-4">
                        <div className="flex items-start justify-between gap-4">
                            <Heading
                                variant="small"
                                title="Residentes"
                                description="Propietarios, inquilinos y familiares."
                            />
                            {can.manageResidents && (
                                <Button variant="outline" asChild>
                                    <Link href={addResident(unit.id)}>
                                        Agregar residente
                                    </Link>
                                </Button>
                            )}
                        </div>

                        {residents.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Todavía no tiene residentes.
                            </p>
                        ) : (
                            <ul className="divide-y rounded-lg border">
                                {residents.map((resident) => (
                                    <li
                                        key={resident.id}
                                        className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm"
                                    >
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium">
                                                    {resident.name}
                                                </span>
                                                <Badge variant="outline">
                                                    {resident.relation_label}
                                                </Badge>
                                                {resident.is_primary && (
                                                    <Badge variant="secondary">
                                                        Principal
                                                    </Badge>
                                                )}
                                                {resident.is_billing_contact && (
                                                    <Badge variant="secondary">
                                                        Cobro
                                                    </Badge>
                                                )}
                                                {resident.until && (
                                                    <Badge variant="outline">
                                                        Hasta{' '}
                                                        {formatDate(
                                                            resident.until,
                                                        )}
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="text-muted-foreground">
                                                {resident.email}
                                                {resident.phone &&
                                                    ` · ${resident.phone}`}
                                            </div>
                                        </div>
                                        {can.manageResidents && (
                                            <div className="flex gap-2">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link
                                                        href={editResident({
                                                            unit: unit.id,
                                                            resident:
                                                                resident.id,
                                                        })}
                                                    >
                                                        Editar
                                                    </Link>
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        removeFromUnit(resident)
                                                    }
                                                >
                                                    Quitar
                                                </Button>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

UnitsShow.layout = (props: { unit: Unit }) => ({
    breadcrumbs: [
        { title: 'Unidades', href: index() },
        { title: props.unit.code, href: show(props.unit.id) },
    ],
});
