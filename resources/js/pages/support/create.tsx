import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { AttachmentsField } from '@/components/support/attachments-field';
import { TEXTAREA } from '@/components/support/reply-form';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, index, store } from '@/routes/support';
import type { SupportChoice } from '@/types';

/**
 * SP1 (PLT-08): un pedido nuevo. Se guarda la página donde estabas y el navegador, para que el soporte
 * pueda ver lo mismo que vos.
 */
export default function SupportCreate({
    organizations,
    organization_id,
    kinds,
    priorities,
    page_url,
    max_files,
    max_kb,
}: {
    organizations: { id: number; name: string }[];
    organization_id: number | null;
    kinds: SupportChoice[];
    priorities: SupportChoice[];
    page_url: string | null;
    max_files: number;
    max_kb: number;
}) {
    const form = useForm<{
        organization_id: number | null;
        kind: string;
        priority: string;
        subject: string;
        body: string;
        page_url: string;
        attachments: File[];
    }>({
        organization_id,
        kind: kinds[0]?.value ?? 'question',
        priority: 'normal',
        subject: '',
        body: '',
        page_url: page_url ?? '',
        attachments: [],
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, { forceFormData: true });
    };

    return (
        <>
            <Head title="Nuevo pedido" />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Nuevo pedido"
                    description="Contanos qué pasó y qué esperabas que pasara. Si es una falla, una captura nos ayuda mucho."
                />

                {organizations.length > 1 && (
                    <Field
                        id="organization_id"
                        label="Administradora"
                        error={form.errors.organization_id}
                    >
                        <NativeSelect
                            id="organization_id"
                            value={form.data.organization_id ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    'organization_id',
                                    Number(event.target.value),
                                )
                            }
                        >
                            {organizations.map((organization) => (
                                <option
                                    key={organization.id}
                                    value={organization.id}
                                >
                                    {organization.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                )}

                <fieldset className="space-y-3">
                    <legend className="text-sm font-medium">
                        ¿De qué se trata?
                    </legend>
                    <div className="grid gap-3 sm:grid-cols-3">
                        {kinds.map((kind) => (
                            <label
                                key={kind.value}
                                className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 has-checked:border-primary"
                            >
                                <input
                                    type="radio"
                                    name="kind"
                                    value={kind.value}
                                    checked={form.data.kind === kind.value}
                                    onChange={() =>
                                        form.setData('kind', kind.value)
                                    }
                                    className="mt-1 accent-primary"
                                />
                                <span className="grid gap-0.5">
                                    <span className="font-medium">
                                        {kind.label}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {kind.description}
                                    </span>
                                </span>
                            </label>
                        ))}
                    </div>
                    {form.errors.kind && (
                        <p className="text-sm text-destructive">
                            {form.errors.kind}
                        </p>
                    )}
                </fieldset>

                <div className="grid gap-6 sm:grid-cols-[1fr_12rem]">
                    <Field
                        id="subject"
                        label="Asunto"
                        error={form.errors.subject}
                    >
                        <Input
                            id="subject"
                            value={form.data.subject}
                            maxLength={150}
                            onChange={(event) =>
                                form.setData('subject', event.target.value)
                            }
                            placeholder="No puedo emitir las expensas de enero"
                            required
                        />
                    </Field>
                    <Field
                        id="priority"
                        label="Prioridad"
                        error={form.errors.priority}
                    >
                        <NativeSelect
                            id="priority"
                            value={form.data.priority}
                            onChange={(event) =>
                                form.setData('priority', event.target.value)
                            }
                        >
                            {priorities.map((priority) => (
                                <option
                                    key={priority.value}
                                    value={priority.value}
                                >
                                    {priority.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>

                <Field
                    id="body"
                    label="Mensaje"
                    hint="Qué estabas haciendo, qué pasó y, si apareció, el mensaje de error."
                    error={form.errors.body}
                >
                    <textarea
                        id="body"
                        rows={8}
                        maxLength={5000}
                        className={TEXTAREA}
                        value={form.data.body}
                        onChange={(event) =>
                            form.setData('body', event.target.value)
                        }
                        required
                    />
                </Field>

                <Field
                    id="page_url"
                    label="Página donde pasó (opcional)"
                    hint="La completamos con la última página que abriste. Podés cambiarla o borrarla."
                    error={form.errors.page_url}
                >
                    <Input
                        id="page_url"
                        value={form.data.page_url}
                        maxLength={500}
                        onChange={(event) =>
                            form.setData('page_url', event.target.value)
                        }
                    />
                </Field>

                <AttachmentsField
                    files={form.data.attachments}
                    onChange={(files) => form.setData('attachments', files)}
                    errors={form.errors}
                    maxFiles={max_files}
                    maxKb={max_kb}
                />

                <Button type="submit" disabled={form.processing}>
                    Enviar el pedido
                </Button>
            </form>
        </>
    );
}

SupportCreate.layout = {
    breadcrumbs: [
        { title: 'Soporte', href: index() },
        { title: 'Nuevo pedido', href: create() },
    ],
};
