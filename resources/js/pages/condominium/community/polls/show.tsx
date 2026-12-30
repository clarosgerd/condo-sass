import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, Lock } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatNumber } from '@/lib/format';
import {
    cancel,
    close,
    edit,
    index,
    open,
    show,
    vote,
} from '@/routes/condominium/community/polls';
import { show as showMeeting } from '@/routes/condominium/community/meetings';
import type { PollDetail } from '@/types';

/**
 * VT1 (COM-03): una votación. El residente vota (por cada vivienda suya, o por él en una encuesta);
 * al cerrar se ve el resultado. Quien administra la abre, la cierra y ve quién votó, nunca qué.
 */
export default function PollShow({ poll }: { poll: PollDetail }) {
    const { timezone } = useTenant();
    const errors = usePage().props.errors as Record<string, string>;
    const weighted = poll.mode === 'aliquot';

    return (
        <>
            <Head title={poll.title} />

            <div className="max-w-3xl space-y-6 p-4">
                <div className="space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge
                            variant={
                                poll.status === 'open' ? 'default' : 'outline'
                            }
                        >
                            {poll.status_label}
                        </Badge>
                        <Badge variant="outline">{poll.mode_label}</Badge>
                    </div>
                    <Heading
                        title={poll.title}
                        description={[
                            poll.mode_description,
                            poll.closes_at && poll.status !== 'closed'
                                ? `Cierra ${formatDateTime(poll.closes_at, timezone)}.`
                                : null,
                            poll.closed_at
                                ? `Cerró ${formatDateTime(poll.closed_at, timezone)}.`
                                : null,
                            poll.quorum_percent
                                ? `Quórum: ${poll.quorum_percent} %.`
                                : null,
                        ]
                            .filter(Boolean)
                            .join(' ')}
                    />
                    {poll.meeting && (
                        <p className="text-sm">
                            De la reunión{' '}
                            <Link
                                href={showMeeting(poll.meeting.id)}
                                className="font-medium underline underline-offset-4"
                            >
                                {poll.meeting.title}
                            </Link>
                            .
                        </p>
                    )}
                    {poll.description && (
                        <p className="whitespace-pre-line">
                            {poll.description}
                        </p>
                    )}
                </div>

                {errors.poll && (
                    <p
                        role="alert"
                        className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                    >
                        {errors.poll}
                    </p>
                )}

                <ManageBar poll={poll} />

                {poll.status === 'open' && <VotePanel poll={poll} />}

                {poll.results && (
                    <section className="space-y-4" aria-labelledby="results">
                        <h2 id="results" className="text-lg font-semibold">
                            Resultado
                        </h2>
                        <ul className="space-y-3">
                            {poll.results.options.map((option) => (
                                <li
                                    key={option.id}
                                    data-result={option.label}
                                    className="space-y-1"
                                >
                                    <div className="flex justify-between gap-4 text-sm">
                                        <span className="font-medium">
                                            {option.label}
                                        </span>
                                        <span>
                                            {formatNumber(option.percent)} % ·{' '}
                                            {weighted
                                                ? `alícuota ${formatNumber(option.weight, 5)}`
                                                : `${option.votes} ${option.votes === 1 ? 'voto' : 'votos'}`}
                                        </span>
                                    </div>
                                    <div className="h-2 overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full rounded-full bg-primary"
                                            style={{
                                                width: `${option.percent}%`,
                                            }}
                                        />
                                    </div>
                                </li>
                            ))}
                        </ul>
                        <p className="text-sm text-muted-foreground">
                            Participación{' '}
                            {formatNumber(poll.results.participation)} % (
                            {poll.results.cast_count} de {poll.eligible_count}{' '}
                            {poll.mode === 'people' ? 'personas' : 'viviendas'}
                            ).{' '}
                            {poll.quorum_percent
                                ? poll.results.quorum_reached
                                    ? 'Llegó al quórum.'
                                    : 'No llegó al quórum: no vale como decisión.'
                                : ''}
                        </p>
                    </section>
                )}

                {poll.turnout && (
                    <section className="space-y-3" aria-labelledby="turnout">
                        <h2 id="turnout" className="text-lg font-semibold">
                            Quién votó ({poll.turnout.cast} de{' '}
                            {poll.turnout.eligible})
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Para recordarles a los que faltan. Qué votó cada uno
                            no se guarda.
                        </p>
                        <ul className="flex flex-wrap gap-2">
                            {poll.turnout.list.map((item, position) => (
                                <li key={position}>
                                    <Badge
                                        variant={
                                            item.voted ? 'secondary' : 'outline'
                                        }
                                        data-voted={item.voted}
                                    >
                                        {item.voted && <Check />}
                                        {item.label}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

function ManageBar({ poll }: { poll: PollDetail }) {
    const post = (url: string, question: string) => {
        if (confirm(question)) {
            router.post(url, {}, { preserveScroll: true });
        }
    };

    if (!poll.can.update && !poll.can.close && !poll.can.cancel) {
        return null;
    }

    return (
        <div className="flex flex-wrap gap-2 rounded-xl border bg-muted/30 p-3">
            {poll.can.update && (
                <Button variant="outline" asChild>
                    <Link href={edit(poll.id)}>Editar</Link>
                </Button>
            )}
            {poll.can.open && (
                <Button
                    onClick={() =>
                        post(
                            open(poll.id).url,
                            '¿Abrir la votación? Les avisamos a los que votan y ya no se puede editar.',
                        )
                    }
                >
                    Abrir y avisar
                </Button>
            )}
            {poll.can.close && (
                <Button
                    onClick={() =>
                        post(
                            close(poll.id).url,
                            '¿Cerrar ahora? Se publica el resultado y nadie más puede votar.',
                        )
                    }
                >
                    Cerrar ahora
                </Button>
            )}
            {poll.can.cancel && (
                <Button
                    variant="ghost"
                    onClick={() =>
                        post(
                            cancel(poll.id).url,
                            '¿Cancelar la votación? Deja de verse y no tiene resultado.',
                        )
                    }
                >
                    Cancelar votación
                </Button>
            )}
        </div>
    );
}

function VotePanel({ poll }: { poll: PollDetail }) {
    const pendingUnits = poll.mine.units.filter((unit) => !unit.voted);
    const form = useForm({
        option_id: '',
        unit_id: pendingUnits.length === 1 ? String(pendingUnits[0].id) : '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (confirm('¿Confirmás tu voto? Una vez emitido no se cambia.')) {
            form.post(vote(poll.id).url, {
                preserveScroll: true,
                onSuccess: () => form.reset('option_id'),
            });
        }
    };

    const voted = poll.mine.units.filter((unit) => unit.voted);
    const person = poll.mine.person;
    const canVote = person
        ? person.eligible && !person.voted
        : pendingUnits.length > 0;

    // Quien administra y no vota (no es propietario ni residente) no necesita el panel.
    if (
        !canVote &&
        voted.length === 0 &&
        !person?.voted &&
        (poll.can.close || poll.can.cancel)
    ) {
        return null;
    }

    return (
        <section
            className="space-y-4 rounded-xl border p-4"
            aria-labelledby="vote"
        >
            <h2 id="vote" className="flex items-center gap-2 font-semibold">
                <Lock className="size-4" />
                Tu voto es secreto
            </h2>

            {voted.length > 0 && (
                <p className="text-sm" data-voted-units>
                    Ya votó:{' '}
                    {voted.map((unit) => `vivienda ${unit.code}`).join(', ')}.
                </p>
            )}
            {person?.voted && <p className="text-sm">Ya votaste.</p>}

            {!canVote && !person?.voted && voted.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    {person
                        ? 'En esta encuesta votan los residentes.'
                        : 'En esta votación votan los propietarios, una vez por vivienda.'}
                </p>
            )}

            {canVote && (
                <form onSubmit={submit} className="space-y-4">
                    {pendingUnits.length > 1 && (
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">
                                Por qué vivienda votás
                            </legend>
                            <div className="flex flex-wrap gap-2">
                                {pendingUnits.map((unit) => (
                                    <label
                                        key={unit.id}
                                        className="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm has-checked:border-primary"
                                    >
                                        <input
                                            type="radio"
                                            name="unit_id"
                                            value={unit.id}
                                            checked={
                                                form.data.unit_id ===
                                                String(unit.id)
                                            }
                                            onChange={() =>
                                                form.setData(
                                                    'unit_id',
                                                    String(unit.id),
                                                )
                                            }
                                            className="accent-primary"
                                        />
                                        {unit.code}
                                    </label>
                                ))}
                            </div>
                            {form.errors.unit_id && (
                                <p className="text-sm text-destructive">
                                    {form.errors.unit_id}
                                </p>
                            )}
                        </fieldset>
                    )}

                    <fieldset className="space-y-2">
                        <legend className="sr-only">Opciones</legend>
                        {poll.options.map((option) => (
                            <label
                                key={option.id}
                                className="flex cursor-pointer items-center gap-3 rounded-lg border p-3 has-checked:border-primary has-checked:bg-primary/5"
                            >
                                <input
                                    type="radio"
                                    name="option_id"
                                    value={option.id}
                                    checked={
                                        form.data.option_id ===
                                        String(option.id)
                                    }
                                    onChange={() =>
                                        form.setData(
                                            'option_id',
                                            String(option.id),
                                        )
                                    }
                                    className="accent-primary"
                                />
                                {option.label}
                            </label>
                        ))}
                        {form.errors.option_id && (
                            <p className="text-sm text-destructive">
                                {form.errors.option_id}
                            </p>
                        )}
                    </fieldset>

                    <Button
                        type="submit"
                        disabled={form.processing || form.data.option_id === ''}
                    >
                        Votar
                        {pendingUnits.length > 1 && form.data.unit_id
                            ? ` por ${pendingUnits.find((unit) => String(unit.id) === form.data.unit_id)?.code}`
                            : ''}
                    </Button>
                </form>
            )}
        </section>
    );
}

PollShow.layout = (props: { poll: PollDetail }) => ({
    breadcrumbs: [
        { title: 'Votaciones', href: index() },
        { title: props.poll.title, href: show(props.poll.id) },
    ],
});
