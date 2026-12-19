import { useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Field } from '@/components/tenancy/field';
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
import { cn } from '@/lib/utils';
import { notes as updateNotes } from '@/routes/condominium/access/visits';

/**
 * M2 (ACC-07): editar las observaciones de una visita, en portería y en la bitácora. El servidor
 * decide quién puede y deja el cambio en la auditoría.
 */
export function EditNotes({
    visit,
    className,
}: {
    visit: {
        id: number;
        name: string | null;
        document: string | null;
        notes: string | null;
    };
    className?: string;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ notes: visit.notes ?? '' });
    const who = visit.name ?? visit.document ?? '';
    const fieldId = `notes-${visit.id}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(updateNotes(visit.id).url, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (next) {
                    // Lo guardado pudo cambiar desde otro teléfono.
                    form.setData('notes', visit.notes ?? '');
                    form.clearErrors();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className={cn('shrink-0 text-muted-foreground', className)}
                    aria-label={`Editar observaciones de ${who}`}
                >
                    <Pencil />
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4" data-form="notes">
                    <DialogHeader>
                        <DialogTitle>Observaciones</DialogTitle>
                        <DialogDescription>
                            Visita de {who}. El cambio queda en la auditoría.
                        </DialogDescription>
                    </DialogHeader>
                    <Field
                        id={fieldId}
                        label="Observaciones"
                        error={form.errors.notes}
                    >
                        <textarea
                            id={fieldId}
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                            rows={4}
                            maxLength={500}
                            autoFocus
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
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
