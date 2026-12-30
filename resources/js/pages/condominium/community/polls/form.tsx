import { Head, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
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
} from '@/routes/condominium/community/polls';
import type { PollForm } from '@/types';

const TEXTAREA =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';

const MAX_OPTIONS = 10;

/**
 * VT1 (COM-03): armar o editar una votación en borrador. Se guarda como borrador; se abre desde su
 * pantalla, y ahí se avisa a los que votan.
 */
export default function PollFormPage({
    poll,
    modes,
    meetings,
    meeting_id,
}: {
    poll: PollForm | null;
    modes: { value: string; label: string; description: string }[];
    /** MT1: las reuniones a las que se puede atar. */
    meetings: { id: number; title: string }[];
    meeting_id: number | null;
}) {
    const form = useForm({
        title: poll?.title ?? '',
        description: poll?.description ?? '',
        mode: poll?.mode ?? 'units',
        quorum_percent:
            poll?.quorum_percent === null || poll?.quorum_percent === undefined
                ? ''
                : String(poll.quorum_percent),
        closes_at: poll?.closes_at ?? '',
        options: poll?.options ?? ['Sí', 'No', 'Me abstengo'],
        meeting_id: meeting_id === null ? '' : String(meeting_id),
    });

    const setOption = (position: number, value: string) =>
        form.setData(
            'options',
            form.data.options.map((option, index) =>
                index === position ? value : option,
            ),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (poll) {
            form.put(update(poll.id).url);
        } else {
            form.post(store().url);
        }
    };

    const title = poll ? 'Editar votación' : 'Nueva votación';
    const optionErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('options'))
        .map(([, message]) => message);

    return (
        <>
            <Head title={title} />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={title}
                    description="Se guarda como borrador. Cuando esté lista, la abrís y les avisamos a los que votan."
                />

                <Field id="title" label="Pregunta" error={form.errors.title}>
                    <Input
                        id="title"
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                        maxLength={150}
                        placeholder="¿Aprobamos pintar la fachada en marzo?"
                        required
                    />
                </Field>

                <Field
                    id="description"
                    label="Detalle (opcional)"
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
                        className={TEXTAREA}
                        placeholder="El presupuesto, quién lo hace, cuánto cuesta por vivienda…"
                    />
                </Field>

                <fieldset className="space-y-3">
                    <legend className="text-sm font-medium">
                        Cómo se cuenta
                    </legend>
                    {modes.map((mode) => (
                        <label
                            key={mode.value}
                            className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 has-checked:border-primary"
                        >
                            <input
                                type="radio"
                                name="mode"
                                value={mode.value}
                                checked={form.data.mode === mode.value}
                                onChange={() =>
                                    form.setData('mode', mode.value)
                                }
                                className="mt-1 accent-primary"
                            />
                            <span className="grid gap-0.5">
                                <span className="font-medium">
                                    {mode.label}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {mode.description}
                                </span>
                            </span>
                        </label>
                    ))}
                    {form.errors.mode && (
                        <p className="text-sm text-destructive">
                            {form.errors.mode}
                        </p>
                    )}
                </fieldset>

                <div className="space-y-3">
                    <p className="text-sm font-medium">Opciones</p>
                    {form.data.options.map((option, position) => (
                        <div key={position} className="flex gap-2">
                            <Input
                                aria-label={`Opción ${position + 1}`}
                                name={`option-${position}`}
                                value={option}
                                onChange={(event) =>
                                    setOption(position, event.target.value)
                                }
                                maxLength={150}
                            />
                            {form.data.options.length > 2 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Sacar la opción ${position + 1}`}
                                    onClick={() =>
                                        form.setData(
                                            'options',
                                            form.data.options.filter(
                                                (_, index) =>
                                                    index !== position,
                                            ),
                                        )
                                    }
                                >
                                    <X />
                                </Button>
                            )}
                        </div>
                    ))}
                    {form.data.options.length < MAX_OPTIONS && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                form.setData('options', [
                                    ...form.data.options,
                                    '',
                                ])
                            }
                        >
                            <Plus />
                            Agregar opción
                        </Button>
                    )}
                    {optionErrors.length > 0 && (
                        <p className="text-sm text-destructive">
                            {optionErrors[0]}
                        </p>
                    )}
                </div>

                {meetings.length > 0 && (
                    <Field
                        id="meeting_id"
                        label="Reunión (opcional)"
                        hint="Si se vota en una reunión, el resultado queda en su acta."
                        error={form.errors.meeting_id}
                    >
                        <select
                            id="meeting_id"
                            value={form.data.meeting_id}
                            onChange={(event) =>
                                form.setData('meeting_id', event.target.value)
                            }
                            className="h-9 w-full rounded-md border border-input bg-transparent px-3 text-base shadow-xs md:text-sm"
                        >
                            <option value="">Ninguna</option>
                            {meetings.map((meeting) => (
                                <option key={meeting.id} value={meeting.id}>
                                    {meeting.title}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}

                <div className="grid gap-6 sm:grid-cols-2">
                    <Field
                        id="closes_at"
                        label="Cierra"
                        hint="Hace falta para abrirla. Se cierra sola a esa hora."
                        error={form.errors.closes_at}
                    >
                        <Input
                            id="closes_at"
                            type="datetime-local"
                            value={form.data.closes_at}
                            onChange={(event) =>
                                form.setData('closes_at', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="quorum_percent"
                        label="Quórum (opcional, %)"
                        hint="La participación mínima para que valga, sobre los que votan."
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
                </div>

                <Button type="submit" disabled={form.processing}>
                    Guardar borrador
                </Button>
            </form>
        </>
    );
}

PollFormPage.layout = (props: { poll: PollForm | null }) => ({
    breadcrumbs: [
        { title: 'Votaciones', href: index() },
        { title: props.poll ? 'Editar' : 'Nueva', href: create() },
    ],
});
