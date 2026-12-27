import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    create,
    index,
    store,
    update,
} from '@/routes/condominium/community/meetings';
import type { MeetingForm } from '@/types';

const TEXTAREA =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';

const SELECT =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-base shadow-xs md:text-sm';

type Choice = { value: string; label: string; description?: string };

/**
 * MT1 (COM-04): armar o editar una reunión. Se guarda como borrador; se convoca desde su pantalla y
 * ahí se avisa a los convocados. Convocada se puede seguir editando (por ejemplo, para pegar el link),
 * pero no cambia a quién se convoca.
 */
export default function MeetingFormPage({
    meeting,
    audiences,
    modalities,
    quorum_bases,
}: {
    meeting: MeetingForm | null;
    audiences: Choice[];
    modalities: Choice[];
    quorum_bases: Choice[];
}) {
    const form = useForm({
        title: meeting?.title ?? '',
        agenda: meeting?.agenda ?? '',
        audience: meeting?.audience ?? 'owners',
        modality: meeting?.modality ?? 'virtual',
        starts_at: meeting?.starts_at ?? '',
        duration_minutes: String(meeting?.duration_minutes ?? 60),
        location: meeting?.location ?? '',
        link: meeting?.link ?? '',
        quorum_basis: meeting?.quorum_basis ?? 'units',
        quorum_percent:
            meeting?.quorum_percent === null ||
            meeting?.quorum_percent === undefined
                ? ''
                : String(meeting.quorum_percent),
    });

    const called = meeting?.status === 'called';
    const hasLink = form.data.modality !== 'in_person';
    const hasPlace = form.data.modality !== 'virtual';
    const assembly = form.data.audience === 'owners';

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (meeting) {
            form.put(update(meeting.id).url);
        } else {
            form.post(store().url);
        }
    };

    const title = meeting ? 'Editar reunión' : 'Nueva reunión';

    return (
        <>
            <Head title={title} />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={title}
                    description={
                        called
                            ? 'Ya está convocada. Si cambiás la fecha, les avisamos de nuevo.'
                            : 'Se guarda como borrador. Cuando esté lista, la convocás y les avisamos.'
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
                        placeholder="Asamblea ordinaria de enero"
                        required
                    />
                </Field>

                <fieldset className="space-y-3" disabled={called}>
                    <legend className="text-sm font-medium">
                        A quién se convoca
                    </legend>
                    {audiences.map((audience) => (
                        <label
                            key={audience.value}
                            className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 has-checked:border-primary has-disabled:cursor-not-allowed has-disabled:opacity-70"
                        >
                            <input
                                type="radio"
                                name="audience"
                                value={audience.value}
                                checked={form.data.audience === audience.value}
                                onChange={() =>
                                    form.setData('audience', audience.value)
                                }
                                className="mt-1 accent-primary"
                            />
                            <span className="grid gap-0.5">
                                <span className="font-medium">
                                    {audience.label}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {audience.description}
                                </span>
                            </span>
                        </label>
                    ))}
                    {form.errors.audience && (
                        <p className="text-sm text-destructive">
                            {form.errors.audience}
                        </p>
                    )}
                </fieldset>

                <div className="grid gap-6 sm:grid-cols-3">
                    <Field
                        id="modality"
                        label="Modalidad"
                        error={form.errors.modality}
                    >
                        <select
                            id="modality"
                            value={form.data.modality}
                            onChange={(event) =>
                                form.setData('modality', event.target.value)
                            }
                            className={SELECT}
                        >
                            {modalities.map((modality) => (
                                <option
                                    key={modality.value}
                                    value={modality.value}
                                >
                                    {modality.label}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field
                        id="starts_at"
                        label="Fecha y hora"
                        hint="Hace falta para convocar."
                        error={form.errors.starts_at}
                    >
                        <Input
                            id="starts_at"
                            type="datetime-local"
                            value={form.data.starts_at}
                            onChange={(event) =>
                                form.setData('starts_at', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="duration_minutes"
                        label="Duración (minutos)"
                        error={form.errors.duration_minutes}
                    >
                        <Input
                            id="duration_minutes"
                            type="number"
                            min={15}
                            max={720}
                            step={15}
                            value={form.data.duration_minutes}
                            onChange={(event) =>
                                form.setData(
                                    'duration_minutes',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                </div>

                {hasLink && (
                    <Field
                        id="link"
                        label="Link de la sala"
                        hint="De Google Meet, Zoom o Jitsi. No se muestra: los convocados entran con «Unirme», que registra la asistencia."
                        error={form.errors.link}
                    >
                        <Input
                            id="link"
                            type="url"
                            value={form.data.link}
                            onChange={(event) =>
                                form.setData('link', event.target.value)
                            }
                            maxLength={500}
                            placeholder="https://meet.google.com/abc-defg-hij"
                        />
                    </Field>
                )}

                {hasPlace && (
                    <Field
                        id="location"
                        label="Lugar"
                        error={form.errors.location}
                    >
                        <Input
                            id="location"
                            value={form.data.location}
                            onChange={(event) =>
                                form.setData('location', event.target.value)
                            }
                            maxLength={200}
                            placeholder="Salón de eventos, planta baja"
                        />
                    </Field>
                )}

                <Field
                    id="agenda"
                    label="Orden del día"
                    hint="Un punto por línea. Hace falta para convocar."
                    error={form.errors.agenda}
                >
                    <textarea
                        id="agenda"
                        value={form.data.agenda}
                        onChange={(event) =>
                            form.setData('agenda', event.target.value)
                        }
                        rows={6}
                        maxLength={4000}
                        className={TEXTAREA}
                        placeholder={
                            'Informe de la administración\nAprobación del presupuesto 2027\nVarios'
                        }
                    />
                </Field>

                {assembly && (
                    <div className="grid gap-6 sm:grid-cols-2">
                        <Field
                            id="quorum_percent"
                            label="Quórum (opcional, %)"
                            hint="La asistencia mínima para que la asamblea sea válida."
                            error={form.errors.quorum_percent}
                        >
                            <Input
                                id="quorum_percent"
                                type="number"
                                min={1}
                                max={100}
                                value={form.data.quorum_percent}
                                onChange={(event) =>
                                    form.setData(
                                        'quorum_percent',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            id="quorum_basis"
                            label="El quórum se mide"
                            error={form.errors.quorum_basis}
                        >
                            <select
                                id="quorum_basis"
                                value={form.data.quorum_basis}
                                onChange={(event) =>
                                    form.setData(
                                        'quorum_basis',
                                        event.target.value,
                                    )
                                }
                                className={SELECT}
                            >
                                {quorum_bases.map((basis) => (
                                    <option
                                        key={basis.value}
                                        value={basis.value}
                                    >
                                        {basis.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                )}

                <Button type="submit" disabled={form.processing}>
                    {called ? 'Guardar' : 'Guardar borrador'}
                </Button>
            </form>
        </>
    );
}

MeetingFormPage.layout = (props: { meeting: MeetingForm | null }) => ({
    breadcrumbs: [
        { title: 'Reuniones', href: index() },
        { title: props.meeting ? 'Editar' : 'Nueva', href: create() },
    ],
});
