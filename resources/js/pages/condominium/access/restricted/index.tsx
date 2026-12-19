import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatNumber } from '@/lib/format';
import { index, store, update } from '@/routes/condominium/access/restricted';

type Person = {
    id: number;
    document: string;
    name: string | null;
    reason: string;
    unit_id: number | null;
    unit: string | null;
    is_active: boolean;
    attempts: number;
    last_attempt_at: string | null;
};

type Option = { value: number; label: string };

export default function RestrictedIndex({
    people,
    units,
}: {
    people: Person[];
    units: Option[];
}) {
    const { timezone } = useTenant();

    return (
        <>
            <Head title="Restringidos" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Personas restringidas"
                        description="Cuando portería anota uno de estos CI ve una alerta con el motivo. El ingreso se registra igual, marcado: el guardia decide si deja pasar."
                    />
                    <PersonDialog
                        units={units}
                        trigger={<Button>Restringir un CI</Button>}
                    />
                </div>

                {people.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay personas restringidas.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        CI y nombre
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Alcance
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Motivo
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Se presentó
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Estado
                                    </th>
                                    <th className="px-4 py-2" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {people.map((person) => (
                                    <tr
                                        key={person.id}
                                        className={
                                            person.is_active
                                                ? ''
                                                : 'text-muted-foreground'
                                        }
                                    >
                                        <td className="px-4 py-2">
                                            <div className="font-medium">
                                                {person.document}
                                            </div>
                                            {person.name && (
                                                <div className="text-muted-foreground">
                                                    {person.name}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-2">
                                            {person.unit ??
                                                'Todo el condominio'}
                                        </td>
                                        <td className="max-w-xs px-4 py-2">
                                            {person.reason}
                                        </td>
                                        <td className="px-4 py-2">
                                            {person.attempts === 0
                                                ? '—'
                                                : `${formatNumber(person.attempts)} ${person.attempts === 1 ? 'vez' : 'veces'}, la última el ${formatDateTime(person.last_attempt_at, timezone)}`}
                                        </td>
                                        <td className="px-4 py-2">
                                            <Badge
                                                variant={
                                                    person.is_active
                                                        ? 'destructive'
                                                        : 'outline'
                                                }
                                            >
                                                {person.is_active
                                                    ? 'Activa'
                                                    : 'Levantada'}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            <PersonDialog
                                                person={person}
                                                units={units}
                                                trigger={
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                    >
                                                        Editar
                                                    </Button>
                                                }
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

function PersonDialog({
    person,
    units,
    trigger,
}: {
    person?: Person;
    units: Option[];
    trigger: ReactNode;
}) {
    const { aUnitLabel } = useTenant();
    const [open, setOpen] = useState(false);
    const form = useForm({
        document: person?.document ?? '',
        name: person?.name ?? '',
        reason: person?.reason ?? '',
        unit_id: person?.unit_id ? String(person.unit_id) : '',
        is_active: person?.is_active ?? true,
    });

    // Si su vivienda se desactivó ya no viene en la lista: se suma para no perder el alcance.
    const options =
        person?.unit_id &&
        !units.some((unit) => Number(unit.value) === person.unit_id)
            ? [
                  ...units,
                  {
                      value: person.unit_id,
                      label: `${person.unit ?? person.unit_id} (inactiva)`,
                  },
              ]
            : units;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const visitOptions = {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);

                if (!person) {
                    form.reset();
                }
            },
        };

        if (person) {
            form.put(update(person.id).url, visitOptions);
        } else {
            form.post(store().url, visitOptions);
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
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {person ? 'Editar restricción' : 'Restringir un CI'}
                        </DialogTitle>
                        <DialogDescription>
                            El motivo lo ve el guardia en la alerta.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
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
                                autoFocus
                            />
                        </Field>
                        <Field
                            id="name"
                            label="Nombre (opcional)"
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
                            />
                        </Field>
                    </div>

                    <Field
                        id="unit_id"
                        label="Alcance"
                        error={form.errors.unit_id}
                        hint={`Para limitarla a ${aUnitLabel}: la alerta sale solo cuando la visita va ahí.`}
                    >
                        <NativeSelect
                            id="unit_id"
                            value={form.data.unit_id}
                            onChange={(event) =>
                                form.setData('unit_id', event.target.value)
                            }
                        >
                            <option value="">Todo el condominio</option>
                            {options.map((unit) => (
                                <option key={unit.value} value={unit.value}>
                                    Solo {unit.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>

                    <Field
                        id="reason"
                        label="Motivo"
                        error={form.errors.reason}
                    >
                        <textarea
                            id="reason"
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            rows={3}
                            maxLength={500}
                            required
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        />
                    </Field>

                    {person && (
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
                                <Label htmlFor="is_active">
                                    Restricción activa
                                </Label>
                            </div>
                            <InputError message={form.errors.is_active} />
                        </div>
                    )}

                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {person ? 'Guardar' : 'Restringir'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

RestrictedIndex.layout = {
    breadcrumbs: [{ title: 'Restringidos', href: index() }],
};
