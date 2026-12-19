import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    index,
    show,
    store,
    update,
} from '@/routes/condominium/community/announcements';
import type { AnnouncementDetail, Option } from '@/types';

export default function AnnouncementForm({
    announcement,
    audiences,
    blocks,
    roles,
}: {
    announcement: AnnouncementDetail | null;
    audiences: Option[];
    blocks: string[];
    roles: Option[];
}) {
    const published = announcement?.published_at != null;
    const form = useForm({
        title: announcement?.title ?? '',
        body: announcement?.body ?? '',
        audience: announcement?.audience ?? 'all',
        audience_value: announcement?.audience_value ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (announcement === null) {
            form.post(store().url);
        } else {
            form.put(update(announcement.id).url);
        }
    };

    const choices =
        form.data.audience === 'block'
            ? blocks.map((block) => ({
                  value: block,
                  label: `Bloque ${block}`,
              }))
            : roles;

    return (
        <>
            <Head
                title={
                    announcement === null
                        ? 'Nuevo comunicado'
                        : 'Editar comunicado'
                }
            />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={
                        announcement === null
                            ? 'Nuevo comunicado'
                            : 'Editar comunicado'
                    }
                    description={
                        published
                            ? 'Ya está publicado: podés corregir el título y el texto, pero no a quién va ni se vuelve a mandar el correo.'
                            : 'Se guarda como borrador. Lo publicás desde el comunicado.'
                    }
                />

                <Field id="title" label="Título" error={form.errors.title}>
                    <Input
                        id="title"
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                        maxLength={150}
                        required
                    />
                </Field>

                <Field
                    id="body"
                    label="Texto"
                    hint="Texto simple; los saltos de línea se respetan."
                    error={form.errors.body}
                >
                    <textarea
                        id="body"
                        value={form.data.body}
                        onChange={(event) =>
                            form.setData('body', event.target.value)
                        }
                        rows={10}
                        maxLength={10000}
                        required
                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                    />
                </Field>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        id="audience"
                        label="Para"
                        error={form.errors.audience}
                    >
                        <NativeSelect
                            id="audience"
                            value={form.data.audience}
                            disabled={published}
                            onChange={(event) =>
                                form.setData({
                                    ...form.data,
                                    audience: event.target
                                        .value as AnnouncementDetail['audience'],
                                    audience_value: '',
                                })
                            }
                        >
                            {audiences.map((audience) => (
                                <option
                                    key={audience.value}
                                    value={audience.value}
                                    disabled={
                                        audience.value === 'block' &&
                                        blocks.length === 0
                                    }
                                >
                                    {audience.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    {form.data.audience !== 'all' && (
                        <Field
                            id="audience_value"
                            label={
                                form.data.audience === 'block'
                                    ? 'Bloque'
                                    : 'Rol'
                            }
                            error={form.errors.audience_value}
                        >
                            <NativeSelect
                                id="audience_value"
                                value={form.data.audience_value}
                                disabled={published}
                                onChange={(event) =>
                                    form.setData(
                                        'audience_value',
                                        event.target.value,
                                    )
                                }
                                required
                            >
                                <option value="">Elegí uno</option>
                                {choices.map((choice) => (
                                    <option
                                        key={choice.value}
                                        value={choice.value}
                                    >
                                        {choice.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                </div>

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {announcement === null ? 'Guardar borrador' : 'Guardar'}
                    </Button>
                    <Button variant="outline" asChild>
                        <Link
                            href={
                                announcement === null
                                    ? index()
                                    : show(announcement.id)
                            }
                        >
                            Cancelar
                        </Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

AnnouncementForm.layout = {
    breadcrumbs: [{ title: 'Comunicados', href: index() }],
};
