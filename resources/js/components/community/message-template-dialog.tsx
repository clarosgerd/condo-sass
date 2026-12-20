import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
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
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/condominium/community/messages';
import type { MessageTemplate } from '@/types';

/** Alta y edición de un mensaje común. */
export function MessageTemplateDialog({
    template,
    topics,
    bodyMax,
    trigger,
}: {
    template?: MessageTemplate;
    topics: string[];
    bodyMax: number;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        topic: template?.topic ?? '',
        title: template?.title ?? '',
        body: template?.body ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);

                if (!template) {
                    form.reset();
                }
            },
        };

        if (template) {
            form.put(update(template.id).url, options);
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
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {template ? 'Editar mensaje' : 'Nuevo mensaje'}
                        </DialogTitle>
                        <DialogDescription>
                            Queda guardado para volver a usarlo.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="topic"
                            label="Tema"
                            error={form.errors.topic}
                        >
                            <Input
                                id="topic"
                                value={form.data.topic}
                                onChange={(event) =>
                                    form.setData('topic', event.target.value)
                                }
                                list="message-topics"
                                maxLength={40}
                                autoComplete="off"
                                required
                            />
                            <datalist id="message-topics">
                                {topics.map((topic) => (
                                    <option key={topic} value={topic} />
                                ))}
                            </datalist>
                        </Field>
                        <Field
                            id="title"
                            label="Título"
                            error={form.errors.title}
                        >
                            <Input
                                id="title"
                                value={form.data.title}
                                onChange={(event) =>
                                    form.setData('title', event.target.value)
                                }
                                maxLength={80}
                                autoComplete="off"
                                required
                            />
                        </Field>
                    </div>

                    <Field
                        id="body"
                        label="Texto"
                        error={form.errors.body}
                        hint="Entre *asteriscos* va en negrita. Entre [corchetes] va lo que cambia cada vez, como [fecha] o [hora]: te lo pide antes de abrir WhatsApp."
                    >
                        <textarea
                            id="body"
                            value={form.data.body}
                            onChange={(event) =>
                                form.setData('body', event.target.value)
                            }
                            rows={10}
                            maxLength={bodyMax}
                            required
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
