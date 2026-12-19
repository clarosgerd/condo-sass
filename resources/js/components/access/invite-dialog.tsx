import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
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
import { useTenant } from '@/hooks/use-tenant';
import type { Option } from '@/types';

export type UnitOption = { value: number; label: string };
export type InviteDefaults = { valid_from: string; valid_until: string };

/**
 * N1 y O3 (ACC-09): el formulario para invitar, del residente y de la administración.
 */
export function InviteDialog({
    action,
    units,
    types,
    defaults,
    maxUses,
}: {
    /** A dónde se manda. */
    action: string;
    units: UnitOption[];
    types: Option[];
    defaults: InviteDefaults;
    maxUses: number;
}) {
    const { aUnitLabel, UnitLabel } = useTenant();
    const [open, setOpen] = useState(false);
    const form = useForm({
        unit_id: units.length === 1 ? String(units[0].value) : '',
        type: types[0]?.value ?? 'person',
        name: '',
        document: '',
        plate: '',
        valid_from: defaults.valid_from,
        valid_until: defaults.valid_until,
        max_uses: '1',
        instructions: '',
    });
    const isGroup = Number(form.data.max_uses) > 1;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // El CI es de una sola persona: en un grupo el campo no se muestra y no se manda.
        form.transform((data) => ({
            ...data,
            document: isGroup ? '' : data.document,
        }));
        form.post(action, { preserveScroll: true });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (next) {
                    form.clearErrors();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button>Invitar</Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Invitar a una visita</DialogTitle>
                        <DialogDescription>
                            Al guardar vas a tener un QR y un código para
                            compartir.
                        </DialogDescription>
                    </DialogHeader>

                    <Field
                        id="name"
                        label="¿A quién esperás?"
                        error={form.errors.name}
                        hint="El nombre de la persona, del grupo o de la empresa."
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

                    <div className="grid gap-4 sm:grid-cols-2">
                        {units.length > 1 && (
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
                            id="max_uses"
                            label="¿Cuántas personas?"
                            error={form.errors.max_uses}
                            hint="Cada una entra con el mismo QR."
                        >
                            <Input
                                id="max_uses"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={maxUses}
                                value={form.data.max_uses}
                                onChange={(event) =>
                                    form.setData('max_uses', event.target.value)
                                }
                                required
                            />
                        </Field>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="valid_from"
                            label="Desde"
                            error={form.errors.valid_from}
                        >
                            <Input
                                id="valid_from"
                                type="datetime-local"
                                value={form.data.valid_from}
                                onChange={(event) =>
                                    form.setData(
                                        'valid_from',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </Field>
                        <Field
                            id="valid_until"
                            label="Hasta"
                            error={form.errors.valid_until}
                        >
                            <Input
                                id="valid_until"
                                type="datetime-local"
                                value={form.data.valid_until}
                                onChange={(event) =>
                                    form.setData(
                                        'valid_until',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </Field>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        {!isGroup && (
                            <Field
                                id="document"
                                label="CI (opcional)"
                                error={form.errors.document}
                            >
                                <Input
                                    id="document"
                                    value={form.data.document}
                                    onChange={(event) =>
                                        form.setData(
                                            'document',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={20}
                                    autoComplete="off"
                                />
                            </Field>
                        )}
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

                    <Field
                        id="instructions"
                        label="Indicaciones (opcional)"
                        error={form.errors.instructions}
                        hint="Las ven tu visita y el guardia."
                    >
                        <textarea
                            id="instructions"
                            value={form.data.instructions}
                            onChange={(event) =>
                                form.setData('instructions', event.target.value)
                            }
                            rows={2}
                            maxLength={500}
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        />
                    </Field>

                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Crear invitación
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
