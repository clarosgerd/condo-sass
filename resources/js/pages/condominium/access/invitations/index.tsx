import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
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
import { formatDateTime, formatNumber } from '@/lib/format';
import { index, show, store } from '@/routes/condominium/access/invitations';
import type { Option } from '@/types';

type Row = {
    id: number;
    name: string;
    type_label: string;
    unit: string | null;
    valid_from: string;
    valid_until: string;
    max_uses: number;
    uses: number;
    status: string;
    status_label: string;
    is_open: boolean;
};

type NumberOption = { value: number; label: string };
type Defaults = { valid_from: string; valid_until: string };

/**
 * N1 (ACC-09): "Mis visitas". El residente invita desde el teléfono y comparte el QR.
 */
export default function MyVisits({
    open,
    past,
    units,
    types,
    defaults,
    max_uses,
}: {
    open: Row[];
    past: Row[];
    units: NumberOption[];
    types: Option[];
    defaults: Defaults;
    max_uses: number;
}) {
    return (
        <>
            <Head title="Mis visitas" />

            <div className="max-w-4xl space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Mis visitas"
                        description="Invitá a quien esperás y compartile el QR: en portería lo muestra y entra sin dar sus datos de nuevo."
                    />
                    <InviteDialog
                        units={units}
                        types={types}
                        defaults={defaults}
                        maxUses={max_uses}
                    />
                </div>

                <section className="space-y-3">
                    <Heading variant="small" title="Vigentes y programadas" />
                    {open.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No tenés invitaciones vigentes.
                        </p>
                    ) : (
                        <InvitationList rows={open} />
                    )}
                </section>

                {past.length > 0 && (
                    <section className="space-y-3">
                        <Heading variant="small" title="Anteriores" />
                        <InvitationList rows={past} />
                    </section>
                )}
            </div>
        </>
    );
}

function InvitationList({ rows }: { rows: Row[] }) {
    const { timezone } = useTenant();

    return (
        <ul className="divide-y rounded-lg border">
            {rows.map((row) => (
                <li key={row.id}>
                    <Link
                        href={show(row.id)}
                        className="flex items-start justify-between gap-3 px-4 py-3 text-sm hover:bg-muted/50"
                    >
                        <div className="min-w-0 space-y-1">
                            <p className="font-medium break-words">
                                {row.name}
                            </p>
                            <p className="text-muted-foreground">
                                {[row.type_label, row.unit]
                                    .filter(Boolean)
                                    .join(' · ')}
                                {row.max_uses > 1 &&
                                    ` · ${formatNumber(row.uses)} de ${formatNumber(row.max_uses)} ingresos`}
                            </p>
                            <p className="text-muted-foreground tabular-nums">
                                {formatDateTime(row.valid_from, timezone)} a{' '}
                                {formatDateTime(row.valid_until, timezone)}
                            </p>
                        </div>
                        <Badge
                            variant={
                                row.status === 'active'
                                    ? 'default'
                                    : row.is_open
                                      ? 'secondary'
                                      : 'outline'
                            }
                            className="shrink-0"
                        >
                            {row.status_label}
                        </Badge>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

function InviteDialog({
    units,
    types,
    defaults,
    maxUses,
}: {
    units: NumberOption[];
    types: Option[];
    defaults: Defaults;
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
        form.post(store().url, { preserveScroll: true });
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

MyVisits.layout = {
    breadcrumbs: [{ title: 'Mis visitas', href: index() }],
};
