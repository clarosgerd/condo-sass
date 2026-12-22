import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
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
import type { CatalogItem, Option } from '@/types';

/** Alta y edición de una categoría (con kinds) o de una ubicación. */
export function CatalogDialog({
    title,
    item,
    kinds,
    storeUrl,
    updateUrl,
    trigger,
}: {
    title: string;
    item?: CatalogItem;
    kinds?: Option[];
    storeUrl: string;
    updateUrl: (id: number) => string;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: item?.name ?? '',
        kind: item?.kind ?? kinds?.[0]?.value ?? '',
        is_active: item?.is_active ?? true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);

                if (!item) {
                    form.reset();
                }
            },
        };

        if (item) {
            form.put(updateUrl(item.id), options);
        } else {
            form.post(storeUrl, options);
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
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>
                            Aparece al crear una tarea.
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
                            autoFocus
                            required
                        />
                    </Field>

                    {kinds && (
                        <Field
                            id="kind"
                            label="Tipo"
                            hint="Arreglo: algo que hay que reparar. Convivencia: ruidos, mascotas y otros temas entre vecinos."
                            error={form.errors.kind}
                        >
                            <NativeSelect
                                id="kind"
                                value={form.data.kind}
                                onChange={(event) =>
                                    form.setData('kind', event.target.value)
                                }
                            >
                                {kinds.map((kind) => (
                                    <option key={kind.value} value={kind.value}>
                                        {kind.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}

                    {item && (
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="is_active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', checked === true)
                                }
                            />
                            <Label htmlFor="is_active">Activa</Label>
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
