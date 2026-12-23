import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { show, start, store, update } from '@/routes/organization/staff';
import type { StaffFileLimits, StaffMember, StaffOption } from '@/types';

const textareaClass =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';

/** PE1 (PER-01): alta o edición de la ficha. */
export default function StaffForm({
    organization,
    member,
    positions,
    limits,
}: {
    organization: { id: number; name: string };
    member: StaffMember | null;
    positions: StaffOption[];
    limits: StaffFileLimits;
}) {
    const form = useForm({
        name: member?.name ?? '',
        document_number: member?.document_number ?? '',
        phone: member?.phone ?? '',
        position: member?.position ?? positions[0]?.value ?? '',
        hired_on: member?.hired_on ?? '',
        is_active: member?.is_active ?? true,
        notes: member?.notes ?? '',
        photo: null as File | null,
        remove_photo: false,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // Con foto va multipart; los booleanos viajan como 1/0 para que PHP los lea.
        form.transform((data) => ({
            ...data,
            is_active: data.is_active ? 1 : 0,
            remove_photo: data.remove_photo ? 1 : 0,
        }));
        form.post(
            member === null
                ? store(organization.id).url
                : update([organization.id, member.id]).url,
            { forceFormData: true },
        );
    };

    const text = (
        key: 'name' | 'document_number' | 'phone',
        label: string,
        props: { hint?: string; maxLength: number; required?: boolean },
    ) => (
        <Field
            id={key}
            label={label}
            hint={props.hint}
            error={form.errors[key]}
        >
            <Input
                id={key}
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
                maxLength={props.maxLength}
                required={props.required}
            />
        </Field>
    );

    return (
        <>
            <Head title={member === null ? 'Nueva persona' : member.name} />

            <form onSubmit={submit} className="max-w-2xl space-y-6 p-4">
                <Heading
                    title={member === null ? 'Nueva persona' : 'Editar ficha'}
                    description="Los datos personales los ven solo la administradora y la administración de los condominios donde trabaja."
                />

                {text('name', 'Nombre y apellido', {
                    maxLength: 120,
                    required: true,
                })}
                <div className="grid items-start gap-4 sm:grid-cols-2">
                    {text('document_number', 'CI', {
                        maxLength: 20,
                        hint: 'Con complemento, si tiene (1234567-1A).',
                    })}
                    {text('phone', 'Teléfono', { maxLength: 30 })}
                </div>
                <div className="grid items-start gap-4 sm:grid-cols-2">
                    <Field
                        id="position"
                        label="Puesto principal"
                        hint="Cada asignación puede tener otro."
                        error={form.errors.position}
                    >
                        <NativeSelect
                            id="position"
                            value={form.data.position}
                            onChange={(event) =>
                                form.setData('position', event.target.value)
                            }
                        >
                            {positions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id="hired_on"
                        label="Fecha de ingreso"
                        error={form.errors.hired_on}
                    >
                        <Input
                            id="hired_on"
                            type="date"
                            value={form.data.hired_on}
                            onChange={(event) =>
                                form.setData('hired_on', event.target.value)
                            }
                        />
                    </Field>
                </div>

                <Field
                    id="photo"
                    label="Foto"
                    hint={`Para reconocerla en portería. JPG, PNG o WebP, hasta ${limits.photo_max_kb / 1024} MB.`}
                    error={form.errors.photo}
                >
                    <div className="flex flex-wrap items-center gap-4">
                        {member?.photo_url && !form.data.remove_photo && (
                            <img
                                src={member.photo_url}
                                alt={`Foto de ${member.name}`}
                                className="size-16 rounded-full object-cover"
                            />
                        )}
                        <Input
                            id="photo"
                            type="file"
                            accept={limits.photo_mimes
                                .split(',')
                                .map((ext) => `.${ext}`)
                                .join(',')}
                            onChange={(event) =>
                                form.setData(
                                    'photo',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                            className="max-w-xs"
                        />
                    </div>
                </Field>
                {member?.photo_url && (
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="remove_photo"
                            checked={form.data.remove_photo}
                            onCheckedChange={(checked) =>
                                form.setData('remove_photo', checked === true)
                            }
                        />
                        <Label htmlFor="remove_photo">Quitar la foto</Label>
                    </div>
                )}

                <Field id="notes" label="Notas" error={form.errors.notes}>
                    <textarea
                        id="notes"
                        rows={3}
                        maxLength={2000}
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                        className={textareaClass}
                    />
                </Field>

                {member !== null && (
                    <div className="space-y-1">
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
                        {member.is_active && !form.data.is_active && (
                            <p className="text-sm text-muted-foreground">
                                Al desactivarla, sus asignaciones abiertas
                                terminan hoy y las que todavía no empezaron se
                                borran.
                            </p>
                        )}
                    </div>
                )}

                <div className="flex gap-3">
                    <Button type="submit" disabled={form.processing}>
                        Guardar
                    </Button>
                    <Button variant="outline" asChild>
                        <Link
                            href={
                                member === null
                                    ? start()
                                    : show([organization.id, member.id])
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

StaffForm.layout = (props: {
    member: StaffMember | null;
    organization: { id: number };
}) => ({
    breadcrumbs: [
        { title: 'Personal', href: start() },
        props.member === null
            ? { title: 'Nueva persona', href: start() }
            : {
                  title: props.member.name,
                  href: show([props.organization.id, props.member.id]),
              },
    ],
});
