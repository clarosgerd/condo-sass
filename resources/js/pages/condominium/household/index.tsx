import { Head, Link, router, useForm } from '@inertiajs/react';
import { Car, PawPrint, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/condominium/household';
import pets from '@/routes/condominium/household/pets';
import vehicles from '@/routes/condominium/household/vehicles';
import { index as lostFound } from '@/routes/condominium/lost-found';
import type { Option, UnitPet, UnitVehicle } from '@/types';

type Can = { create: boolean; view_all: boolean; report_lost: boolean };

/**
 * PV1 (ACC-20): mascotas y vehículos por vivienda. Un residente ve y carga los de su vivienda;
 * portería busca entre todos; la administración, además, carga o corrige los de cualquiera.
 */
export default function HouseholdIndex({
    pets: petList,
    vehicles: vehicleList,
    units,
    species,
    kinds,
    filters,
    limit,
    photo_max_kb,
    can,
}: {
    pets: UnitPet[];
    vehicles: UnitVehicle[];
    units: Option[];
    species: Option[];
    kinds: Option[];
    filters: { search: string | null; unit: number | null };
    limit: number;
    photo_max_kb: number;
    can: Can;
}) {
    const [pet, setPet] = useState<UnitPet | 'new' | null>(null);
    const [vehicle, setVehicle] = useState<UnitVehicle | 'new' | null>(null);
    // La vivienda se muestra si ve varias.
    const showUnit = can.view_all || units.length > 1;
    const filtered = filters.search !== null || filters.unit !== null;

    return (
        <>
            <Head title="Mascotas y vehículos" />

            <div className="max-w-5xl space-y-8 p-4">
                <Heading
                    title="Mascotas y vehículos"
                    description={
                        can.view_all
                            ? 'De todas las viviendas. Buscá por placa, nombre de la mascota o vivienda.'
                            : 'Los de tu vivienda. Los ven portería y la administración, no los vecinos.'
                    }
                />

                {can.view_all && <Search filters={filters} />}

                {!can.view_all && units.length === 0 && (
                    <p className="text-muted-foreground">
                        No figurás en ninguna vivienda: pedile a la
                        administración que te agregue.
                    </p>
                )}

                <section className="space-y-3" aria-labelledby="vehicles">
                    <div className="flex items-center justify-between gap-4">
                        <h2 id="vehicles" className="text-lg font-semibold">
                            Vehículos
                        </h2>
                        {can.create && units.length > 0 && (
                            <Button size="sm" onClick={() => setVehicle('new')}>
                                <Plus />
                                Agregar vehículo
                            </Button>
                        )}
                    </div>
                    {vehicleList.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {filtered
                                ? 'Ningún vehículo coincide.'
                                : 'No hay vehículos cargados.'}
                        </p>
                    ) : (
                        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {vehicleList.map((item) => (
                                <VehicleCard
                                    key={item.id}
                                    vehicle={item}
                                    showUnit={showUnit}
                                    onEdit={() => setVehicle(item)}
                                />
                            ))}
                        </ul>
                    )}
                    {vehicleList.length >= limit && (
                        <p className="text-sm text-muted-foreground">
                            Se muestran los primeros {limit}. Buscá para afinar.
                        </p>
                    )}
                </section>

                <section className="space-y-3" aria-labelledby="pets">
                    <div className="flex items-center justify-between gap-4">
                        <h2 id="pets" className="text-lg font-semibold">
                            Mascotas
                        </h2>
                        {can.create && units.length > 0 && (
                            <Button size="sm" onClick={() => setPet('new')}>
                                <Plus />
                                Agregar mascota
                            </Button>
                        )}
                    </div>
                    {petList.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {filtered
                                ? 'Ninguna mascota coincide.'
                                : 'No hay mascotas cargadas.'}
                        </p>
                    ) : (
                        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {petList.map((item) => (
                                <PetCard
                                    key={item.id}
                                    pet={item}
                                    showUnit={showUnit}
                                    canReportLost={can.report_lost}
                                    onEdit={() => setPet(item)}
                                />
                            ))}
                        </ul>
                    )}
                    {petList.length >= limit && (
                        <p className="text-sm text-muted-foreground">
                            Se muestran las primeras {limit}. Buscá para afinar.
                        </p>
                    )}
                </section>
            </div>

            {vehicle !== null && (
                <VehicleDialog
                    vehicle={vehicle === 'new' ? null : vehicle}
                    units={units}
                    kinds={kinds}
                    onClose={() => setVehicle(null)}
                />
            )}
            {pet !== null && (
                <PetDialog
                    pet={pet === 'new' ? null : pet}
                    units={units}
                    species={species}
                    photoMaxKb={photo_max_kb}
                    onClose={() => setPet(null)}
                />
            )}
        </>
    );
}

function Search({
    filters,
}: {
    filters: { search: string | null; unit: number | null };
}) {
    const [search, setSearch] = useState(filters.search ?? '');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            index({ query: search.trim() === '' ? {} : { buscar: search } })
                .url,
            {},
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <form onSubmit={submit} className="flex flex-wrap gap-2" role="search">
            <Input
                id="search"
                aria-label="Buscar"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Placa, mascota o vivienda"
                autoComplete="off"
                className="max-w-xs"
            />
            <Button type="submit" variant="outline">
                Buscar
            </Button>
            {(filters.search !== null || filters.unit !== null) && (
                <Button variant="ghost" asChild>
                    <Link href={index()}>Ver todos</Link>
                </Button>
            )}
        </form>
    );
}

function Actions({
    can,
    label,
    onEdit,
    onDelete,
}: {
    can: { update: boolean; delete: boolean };
    label: string;
    onEdit: () => void;
    onDelete: () => void;
}) {
    return (
        <>
            {can.update && (
                <Button size="sm" variant="outline" onClick={onEdit}>
                    Editar
                </Button>
            )}
            {can.delete && (
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => {
                        if (confirm(`¿Borrar ${label}?`)) {
                            onDelete();
                        }
                    }}
                >
                    Borrar
                </Button>
            )}
        </>
    );
}

function VehicleCard({
    vehicle,
    showUnit,
    onEdit,
}: {
    vehicle: UnitVehicle;
    showUnit: boolean;
    onEdit: () => void;
}) {
    return (
        <li
            data-vehicle={vehicle.plate}
            className="flex flex-col gap-2 rounded-xl border p-4"
        >
            <div className="flex items-center gap-2">
                <Car className="size-5 text-muted-foreground" />
                <span className="font-mono text-lg font-semibold tracking-wider">
                    {vehicle.plate}
                </span>
                <Badge variant="outline">{vehicle.kind_label}</Badge>
            </div>
            <p className="text-sm text-muted-foreground">
                {[
                    vehicle.description,
                    showUnit && vehicle.unit
                        ? `Vivienda ${vehicle.unit}`
                        : null,
                ]
                    .filter(Boolean)
                    .join(' · ') || 'Sin descripción'}
            </p>
            {(vehicle.can.update || vehicle.can.delete) && (
                <div className="mt-auto flex flex-wrap gap-2 pt-1">
                    <Actions
                        can={vehicle.can}
                        label={`el vehículo ${vehicle.plate}`}
                        onEdit={onEdit}
                        onDelete={() =>
                            router.delete(vehicles.destroy(vehicle.id).url, {
                                preserveScroll: true,
                            })
                        }
                    />
                </div>
            )}
        </li>
    );
}

function PetCard({
    pet,
    showUnit,
    canReportLost,
    onEdit,
}: {
    pet: UnitPet;
    showUnit: boolean;
    canReportLost: boolean;
    onEdit: () => void;
}) {
    return (
        <li
            data-pet={pet.name}
            className="flex flex-col overflow-hidden rounded-xl border"
        >
            {pet.photo_url ? (
                <img
                    src={pet.photo_url}
                    alt={pet.name}
                    className="aspect-video w-full bg-muted object-cover"
                    loading="lazy"
                />
            ) : (
                <div className="flex aspect-video w-full items-center justify-center bg-muted">
                    <PawPrint className="size-10 text-muted-foreground" />
                </div>
            )}
            <div className="flex flex-1 flex-col gap-2 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-semibold">{pet.name}</span>
                    <Badge variant="outline">{pet.species_label}</Badge>
                </div>
                {(pet.description || (showUnit && pet.unit)) && (
                    <p className="text-sm text-muted-foreground">
                        {[
                            pet.description,
                            showUnit && pet.unit
                                ? `Vivienda ${pet.unit}`
                                : null,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                )}
                {(pet.can.update || pet.can.delete) && (
                    <div className="mt-auto flex flex-wrap gap-2 pt-1">
                        {canReportLost && pet.can.update && (
                            <Button size="sm" variant="destructive" asChild>
                                <Link
                                    href={lostFound({
                                        query: { mascota: pet.id },
                                    })}
                                >
                                    Se perdió
                                </Link>
                            </Button>
                        )}
                        <Actions
                            can={pet.can}
                            label={`a ${pet.name}`}
                            onEdit={onEdit}
                            onDelete={() =>
                                router.delete(pets.destroy(pet.id).url, {
                                    preserveScroll: true,
                                })
                            }
                        />
                    </div>
                )}
            </div>
        </li>
    );
}

function UnitField({
    units,
    value,
    error,
    onChange,
}: {
    units: Option[];
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    if (units.length === 1) {
        return error ? (
            <p className="text-sm text-destructive">{error}</p>
        ) : null;
    }

    return (
        <Field id="unit_id" label="Vivienda" error={error}>
            <NativeSelect
                id="unit_id"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                required
            >
                <option value="">Elegí una</option>
                {units.map((unit) => (
                    <option key={unit.value} value={unit.value}>
                        {unit.label}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );
}

function VehicleDialog({
    vehicle,
    units,
    kinds,
    onClose,
}: {
    vehicle: UnitVehicle | null;
    units: Option[];
    kinds: Option[];
    onClose: () => void;
}) {
    const form = useForm({
        unit_id: vehicle
            ? String(vehicle.unit_id)
            : units.length === 1
              ? units[0].value
              : '',
        plate: vehicle?.plate ?? '',
        kind: vehicle?.kind ?? 'car',
        description: vehicle?.description ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (vehicle) {
            form.put(vehicles.update(vehicle.id).url, options);
        } else {
            form.post(vehicles.store().url, options);
        }
    };

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {vehicle
                                ? `Editar ${vehicle.plate}`
                                : 'Agregar un vehículo'}
                        </DialogTitle>
                        <DialogDescription>
                            Portería busca la placa para saber de qué vivienda
                            es.
                        </DialogDescription>
                    </DialogHeader>
                    <UnitField
                        units={units}
                        value={form.data.unit_id}
                        error={form.errors.unit_id}
                        onChange={(value) => form.setData('unit_id', value)}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="plate"
                            label="Placa"
                            error={form.errors.plate}
                        >
                            <Input
                                id="plate"
                                value={form.data.plate}
                                onChange={(event) =>
                                    form.setData('plate', event.target.value)
                                }
                                maxLength={12}
                                autoCapitalize="characters"
                                autoComplete="off"
                                placeholder="2345ABC"
                                className="uppercase"
                                required
                            />
                        </Field>
                        <Field
                            id="kind"
                            label="Qué es"
                            error={form.errors.kind}
                        >
                            <NativeSelect
                                id="kind"
                                value={form.data.kind}
                                onChange={(event) =>
                                    form.setData(
                                        'kind',
                                        event.target
                                            .value as UnitVehicle['kind'],
                                    )
                                }
                            >
                                {kinds.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </div>
                    <Field
                        id="description"
                        label="Marca, modelo y color (opcional)"
                        error={form.errors.description}
                    >
                        <Input
                            id="description"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            maxLength={80}
                            placeholder="Toyota Yaris blanco"
                            autoComplete="off"
                        />
                    </Field>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function PetDialog({
    pet,
    units,
    species,
    photoMaxKb,
    onClose,
}: {
    pet: UnitPet | null;
    units: Option[];
    species: Option[];
    photoMaxKb: number;
    onClose: () => void;
}) {
    const form = useForm<{
        unit_id: string;
        name: string;
        species: string;
        description: string;
        photo: File | null;
        remove_photo: boolean;
    }>({
        unit_id: pet
            ? String(pet.unit_id)
            : units.length === 1
              ? units[0].value
              : '',
        name: pet?.name ?? '',
        species: pet?.species ?? 'dog',
        description: pet?.description ?? '',
        photo: null,
        remove_photo: false,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(pet ? pets.update(pet.id).url : pets.store().url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {pet
                                ? `Editar a ${pet.name}`
                                : 'Agregar una mascota'}
                        </DialogTitle>
                        <DialogDescription>
                            Si se pierde, desde acá la publicás en perdidos y
                            encontrados con su foto.
                        </DialogDescription>
                    </DialogHeader>
                    <UnitField
                        units={units}
                        value={form.data.unit_id}
                        error={form.errors.unit_id}
                        onChange={(value) => form.setData('unit_id', value)}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="name"
                            label="Nombre"
                            error={form.errors.name}
                        >
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                maxLength={60}
                                autoComplete="off"
                                required
                            />
                        </Field>
                        <Field
                            id="species"
                            label="Qué es"
                            error={form.errors.species}
                        >
                            <NativeSelect
                                id="species"
                                value={form.data.species}
                                onChange={(event) =>
                                    form.setData('species', event.target.value)
                                }
                            >
                                {species.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </div>
                    <Field
                        id="description"
                        label="Raza, color y señas (opcional)"
                        error={form.errors.description}
                    >
                        <Input
                            id="description"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            maxLength={200}
                            placeholder="Salchicha marrón, collar rojo"
                            autoComplete="off"
                        />
                    </Field>
                    <Field
                        id="photo"
                        label={
                            pet?.photo_url
                                ? 'Cambiar la foto'
                                : 'Foto (opcional)'
                        }
                        error={form.errors.photo}
                        hint={`JPG, PNG o WebP, hasta ${Math.round(photoMaxKb / 1024)} MB.`}
                    >
                        <Input
                            id="photo"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            onChange={(event) =>
                                form.setData(
                                    'photo',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>
                    {pet?.photo_url && form.data.photo === null && (
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="remove_photo"
                                checked={form.data.remove_photo}
                                onCheckedChange={(checked) =>
                                    form.setData(
                                        'remove_photo',
                                        checked === true,
                                    )
                                }
                            />
                            <Label htmlFor="remove_photo">Sacar la foto</Label>
                        </div>
                    )}
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

HouseholdIndex.layout = {
    breadcrumbs: [{ title: 'Mascotas y vehículos', href: index() }],
};
