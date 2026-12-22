import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { acceptOf, filesProblem, uploadFiles } from '@/lib/uploads';
import { index, store } from '@/routes/condominium/requests';
import { store as storeFile } from '@/routes/condominium/requests/attachments';
import type { FileLimits, Option, PublicTask } from '@/types';

/** T1 (TAR-06): una solicitud a la administración. Las fotos se suben después de enviarla. */
export default function RequestForm({
    categories,
    locations,
    tasks,
    limits,
}: {
    categories: (Option & { coexistence: boolean })[];
    locations: Option[];
    tasks: PublicTask[];
    limits: FileLimits;
}) {
    const form = useForm({
        category_id: '',
        location_id: '',
        title: '',
        description: '',
    });
    const [files, setFiles] = useState<File[]>([]);
    const [problem, setProblem] = useState<string | null>(null);
    const category = categories.find(
        (option) => option.value === form.data.category_id,
    );
    const known = tasks.filter(
        (task) => task.category_id === form.data.category_id,
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, {
            onSuccess: (page) => {
                const { request } = page.props as unknown as {
                    request?: { id: number };
                };

                if (request) {
                    uploadFiles(storeFile(request.id).url, files, (message) =>
                        toast.error(message),
                    );
                }
            },
        });
    };

    return (
        <>
            <Head title="Nueva solicitud" />

            <form onSubmit={submit} className="max-w-xl space-y-6 p-4">
                <Heading
                    title="Nueva solicitud"
                    description="La recibe la administración. Los demás residentes no ven quién la envió."
                />

                <Field
                    id="category_id"
                    label="¿De qué se trata?"
                    error={form.errors.category_id}
                >
                    <NativeSelect
                        id="category_id"
                        value={form.data.category_id}
                        onChange={(event) =>
                            form.setData('category_id', event.target.value)
                        }
                        required
                    >
                        <option value="">Elegí una categoría</option>
                        {categories.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>

                {category?.coexistence && (
                    <p className="rounded-lg border p-3 text-sm">
                        Si está pasando ahora, avisá a portería. La solicitud
                        sirve para dejar constancia.
                    </p>
                )}

                {known.length > 0 && (
                    <div
                        data-known
                        className="space-y-2 rounded-lg border p-3 text-sm"
                    >
                        <p className="font-medium">Ya se está atendiendo:</p>
                        <ul className="list-disc space-y-1 pl-5">
                            {known.map((task) => (
                                <li key={task.id}>
                                    {task.title}
                                    {task.location &&
                                        ` (${task.location})`} ·{' '}
                                    {task.status_label}
                                </li>
                            ))}
                        </ul>
                        <p className="text-muted-foreground">
                            Si es lo mismo, no hace falta que lo envíes de
                            nuevo.
                        </p>
                    </div>
                )}

                <Field id="title" label="¿Qué pasa?" error={form.errors.title}>
                    <Input
                        id="title"
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                        maxLength={150}
                        placeholder="No prende la luz del pasillo"
                        required
                    />
                </Field>

                <Field
                    id="location_id"
                    label="¿Dónde?"
                    error={form.errors.location_id}
                >
                    <NativeSelect
                        id="location_id"
                        value={form.data.location_id}
                        onChange={(event) =>
                            form.setData('location_id', event.target.value)
                        }
                    >
                        <option value="">Otro lugar</option>
                        {locations.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>

                <Field
                    id="description"
                    label="Detalles (opcional)"
                    error={form.errors.description}
                >
                    <textarea
                        id="description"
                        value={form.data.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                        rows={4}
                        maxLength={2000}
                        placeholder="Piso, bloque, desde cuándo"
                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                    />
                </Field>

                <Field
                    id="files"
                    label="Fotos (opcional)"
                    hint={`Hasta ${limits.files} archivos de ${Math.round(limits.max_kb / 1024)} MB.`}
                    error={problem ?? undefined}
                >
                    <Input
                        id="files"
                        type="file"
                        multiple
                        accept={acceptOf(limits.mimes)}
                        onChange={(event) => {
                            const chosen = [...(event.target.files ?? [])];
                            const found = filesProblem(
                                chosen,
                                limits,
                                limits.files,
                            );
                            setProblem(found);
                            setFiles(found === null ? chosen : []);

                            if (found !== null) {
                                event.target.value = '';
                            }
                        }}
                    />
                </Field>

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        Enviar
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Cancelar</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

RequestForm.layout = {
    breadcrumbs: [{ title: 'Solicitudes', href: index() }],
};
