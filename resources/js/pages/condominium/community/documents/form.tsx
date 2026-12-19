import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatFileSize } from '@/lib/format';
import { index, store, update } from '@/routes/condominium/community/documents';
import type { CommunityDocument, Option } from '@/types';

export default function DocumentForm({
    document,
    categories,
    roles,
    mimes,
    max_kb,
}: {
    document: CommunityDocument | null;
    categories: Option[];
    roles: Option[];
    mimes: string;
    max_kb: number;
}) {
    const form = useForm<{
        title: string;
        category: string;
        roles: string[];
        file: File | null;
    }>({
        title: document?.title ?? '',
        category: document?.category ?? 'rules',
        roles: document?.roles ?? roles.map((role) => role.value),
        file: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (document === null) {
            form.post(store().url, { forceFormData: true });
        } else {
            // Un PUT multipart no trae el archivo en PHP: va como POST con _method.
            form.transform((data) => ({ ...data, _method: 'put' }));
            form.post(update(document.id).url, { forceFormData: true });
        }
    };

    const toggle = (role: string, checked: boolean) =>
        form.setData(
            'roles',
            checked
                ? [...form.data.roles, role]
                : form.data.roles.filter((value) => value !== role),
        );

    const title = document === null ? 'Subir documento' : 'Editar documento';
    const accept = mimes
        .split(',')
        .map((extension) => `.${extension}`)
        .join(',');

    return (
        <>
            <Head title={title} />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={title}
                    description="Elegí quién lo ve. La administración ve todos los documentos; mantenimiento, ninguno."
                />

                <div className="grid gap-4 sm:grid-cols-[2fr_1fr]">
                    <Field id="title" label="Título" error={form.errors.title}>
                        <Input
                            id="title"
                            value={form.data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                            maxLength={150}
                            required
                            autoFocus
                            placeholder="Reglamento interno 2026"
                        />
                    </Field>
                    <Field
                        id="category"
                        label="Categoría"
                        error={form.errors.category}
                    >
                        <NativeSelect
                            id="category"
                            value={form.data.category}
                            onChange={(event) =>
                                form.setData('category', event.target.value)
                            }
                        >
                            {categories.map((category) => (
                                <option
                                    key={category.value}
                                    value={category.value}
                                >
                                    {category.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>

                <fieldset className="space-y-3">
                    <legend className="text-sm font-medium">Lo ven</legend>
                    <div className="flex flex-wrap gap-x-6 gap-y-3">
                        {roles.map((role) => (
                            <div
                                key={role.value}
                                className="flex items-center gap-2"
                            >
                                <Checkbox
                                    id={`role_${role.value}`}
                                    checked={form.data.roles.includes(
                                        role.value,
                                    )}
                                    onCheckedChange={(checked) =>
                                        toggle(role.value, checked === true)
                                    }
                                />
                                <Label
                                    htmlFor={`role_${role.value}`}
                                    className="font-normal"
                                >
                                    {role.label}
                                </Label>
                            </div>
                        ))}
                    </div>
                    {form.errors.roles && (
                        <p className="text-sm text-destructive">
                            {form.errors.roles}
                        </p>
                    )}
                </fieldset>

                <Field
                    id="file"
                    label={document === null ? 'Archivo' : 'Reemplazar archivo'}
                    hint={
                        document === null
                            ? `PDF, Word, Excel, OpenDocument o imagen, hasta ${Math.round(max_kb / 1024)} MB.`
                            : `Ahora: ${document.file_name} (${formatFileSize(document.file_size)}). Dejalo vacío para mantenerlo.`
                    }
                    error={form.errors.file}
                >
                    <Input
                        id="file"
                        type="file"
                        accept={accept}
                        required={document === null}
                        onChange={(event) =>
                            form.setData(
                                'file',
                                event.target.files?.[0] ?? null,
                            )
                        }
                    />
                </Field>

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {document === null ? 'Subir' : 'Guardar'}
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Cancelar</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

DocumentForm.layout = {
    breadcrumbs: [{ title: 'Documentos', href: index() }],
};
