import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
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
import { index, store, update } from '@/routes/condominium/access/points';

type Point = { id: number; name: string; is_active: boolean };

export default function AccessPointsIndex({ points }: { points: Point[] }) {
    return (
        <>
            <Head title="Puntos de acceso" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Puntos de acceso"
                        description="Por dónde entran las visitas: la puerta principal, el ingreso vehicular… Portería elige uno al registrar. Uno inactivo deja de ofrecerse, pero las visitas que ya tiene se conservan."
                    />
                    <PointDialog
                        trigger={<Button>Nuevo punto de acceso</Button>}
                    />
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Nombre
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Estado
                                </th>
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {points.map((point) => (
                                <tr
                                    key={point.id}
                                    className={
                                        point.is_active
                                            ? ''
                                            : 'text-muted-foreground'
                                    }
                                >
                                    <td className="px-4 py-2 font-medium">
                                        {point.name}
                                    </td>
                                    <td className="px-4 py-2">
                                        <Badge
                                            variant={
                                                point.is_active
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {point.is_active
                                                ? 'Activo'
                                                : 'Inactivo'}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        <PointDialog
                                            point={point}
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
            </div>
        </>
    );
}

function PointDialog({
    point,
    trigger,
}: {
    point?: Point;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: point?.name ?? '',
        is_active: point?.is_active ?? true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);

                if (!point) {
                    form.reset();
                }
            },
        };

        if (point) {
            form.put(update(point.id).url, options);
        } else {
            form.post(store().url, options);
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
                            {point
                                ? 'Editar punto de acceso'
                                : 'Nuevo punto de acceso'}
                        </DialogTitle>
                        <DialogDescription>
                            Un nombre corto, como lo dicen en portería.
                        </DialogDescription>
                    </DialogHeader>

                    <Field id="name" label="Nombre" error={form.errors.name}>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            maxLength={60}
                            placeholder="Vehicular"
                            autoFocus
                            required
                        />
                    </Field>

                    {point && (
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
                                <Label htmlFor="is_active">Activo</Label>
                            </div>
                            <InputError message={form.errors.is_active} />
                        </div>
                    )}

                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {point ? 'Guardar' : 'Crear'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

AccessPointsIndex.layout = {
    breadcrumbs: [{ title: 'Puntos de acceso', href: index() }],
};
