import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenant } from '@/hooks/use-tenant';
import type { Option } from '@/types';

export type AuthorizedVisitor = {
    id: number;
    type: string;
    type_label: string;
    name: string;
    document: string;
    plate: string | null;
    unit: string | null;
    days: number[];
    starts_at: string | null;
    ends_at: string | null;
    schedule: string;
    is_active: boolean;
};

type UnitOption = { value: number; label: string };

const DAYS = [
    { value: 1, label: 'Lun' },
    { value: 2, label: 'Mar' },
    { value: 3, label: 'Mié' },
    { value: 4, label: 'Jue' },
    { value: 5, label: 'Vie' },
    { value: 6, label: 'Sáb' },
    { value: 7, label: 'Dom' },
];

/**
 * P1 (ACC-11): alta y edición de una visita frecuente, del residente y de la administración. La
 * unidad solo se elige en el alta.
 */
export function AuthorizedVisitorDialog({
    visitor,
    action,
    units,
    types,
    trigger,
}: {
    visitor?: AuthorizedVisitor;
    /** A dónde se manda: POST en el alta, PUT al editar. */
    action: string;
    units: UnitOption[];
    types: Option[];
    trigger: ReactNode;
}) {
    const { aUnitLabel, UnitLabel } = useTenant();
    const [open, setOpen] = useState(false);
    const form = useForm({
        unit_id: units.length === 1 ? String(units[0].value) : '',
        type: visitor?.type ?? types[0]?.value ?? 'domestic',
        name: visitor?.name ?? '',
        document: visitor?.document ?? '',
        plate: visitor?.plate ?? '',
        days: visitor?.days ?? [1, 2, 3, 4, 5],
        starts_at: visitor?.starts_at ?? '',
        ends_at: visitor?.ends_at ?? '',
        is_active: visitor?.is_active ?? true,
    });
    const { starts_at: startsAt, ends_at: endsAt } = form.data;
    const overnight = startsAt !== '' && endsAt !== '' && endsAt < startsAt;

    const toggleDay = (day: number, checked: boolean) =>
        form.setData(
            'days',
            checked
                ? [...form.data.days, day].sort((a, b) => a - b)
                : form.data.days.filter((value) => value !== day),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);

                if (!visitor) {
                    form.reset();
                }
            },
        };

        if (visitor) {
            form.put(action, options);
        } else {
            form.post(action, options);
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    form.clearErrors();
                }
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {visitor
                                ? 'Editar visita frecuente'
                                : 'Agregar visita frecuente'}
                        </DialogTitle>
                        <DialogDescription>
                            Alguien que viene seguido, con sus días y su
                            horario.
                        </DialogDescription>
                    </DialogHeader>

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
                                maxLength={120}
                                autoComplete="off"
                                required
                                autoFocus
                            />
                        </Field>
                        <Field
                            id="document"
                            label="CI"
                            error={form.errors.document}
                        >
                            <Input
                                id="document"
                                value={form.data.document}
                                onChange={(event) =>
                                    form.setData('document', event.target.value)
                                }
                                maxLength={20}
                                autoComplete="off"
                                required
                            />
                        </Field>
                        {!visitor && units.length > 1 && (
                            <Field
                                id="unit_id"
                                label={UnitLabel}
                                error={form.errors.unit_id}
                            >
                                <NativeSelect
                                    id="unit_id"
                                    value={form.data.unit_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'unit_id',
                                            event.target.value,
                                        )
                                    }
                                    required
                                >
                                    <option value="">Elegí {aUnitLabel}</option>
                                    {units.map((unit) => (
                                        <option
                                            key={unit.value}
                                            value={unit.value}
                                        >
                                            {unit.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        )}
                        <Field id="type" label="Tipo" error={form.errors.type}>
                            <NativeSelect
                                id="type"
                                value={form.data.type}
                                onChange={(event) =>
                                    form.setData('type', event.target.value)
                                }
                            >
                                {types.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="plate"
                            label="Placa (opcional)"
                            error={form.errors.plate}
                        >
                            <Input
                                id="plate"
                                value={form.data.plate}
                                onChange={(event) =>
                                    form.setData('plate', event.target.value)
                                }
                                maxLength={12}
                                autoComplete="off"
                            />
                        </Field>
                    </div>

                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm leading-none font-medium">
                            ¿Qué días viene?
                        </legend>
                        <div className="flex flex-wrap gap-x-4 gap-y-3">
                            {DAYS.map((day) => (
                                <div
                                    key={day.value}
                                    className="flex items-center gap-2"
                                >
                                    <Checkbox
                                        id={`day-${day.value}`}
                                        checked={form.data.days.includes(
                                            day.value,
                                        )}
                                        onCheckedChange={(checked) =>
                                            toggleDay(
                                                day.value,
                                                checked === true,
                                            )
                                        }
                                    />
                                    <Label htmlFor={`day-${day.value}`}>
                                        {day.label}
                                    </Label>
                                </div>
                            ))}
                        </div>
                        <InputError message={form.errors.days} />
                    </fieldset>

                    <div className="grid gap-2">
                        <div className="grid grid-cols-2 gap-4">
                            <Field
                                id="starts_at"
                                label="Desde"
                                error={form.errors.starts_at}
                            >
                                <Input
                                    id="starts_at"
                                    type="time"
                                    value={startsAt}
                                    onChange={(event) =>
                                        form.setData(
                                            'starts_at',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                id="ends_at"
                                label="Hasta"
                                error={form.errors.ends_at}
                            >
                                <Input
                                    id="ends_at"
                                    type="time"
                                    value={endsAt}
                                    onChange={(event) =>
                                        form.setData(
                                            'ends_at',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {overnight
                                ? 'Termina al día siguiente.'
                                : 'Sin horas, vale todo el día.'}
                        </p>
                    </div>

                    {visitor && (
                        <div className="grid gap-2">
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="is_active"
                                    checked={form.data.is_active}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'is_active',
                                            checked === true,
                                        )
                                    }
                                />
                                <Label htmlFor="is_active">Activa</Label>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Desmarcala para pausarla, por ejemplo en
                                vacaciones.
                            </p>
                            <InputError message={form.errors.is_active} />
                        </div>
                    )}

                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {visitor ? 'Guardar' : 'Agregar'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
