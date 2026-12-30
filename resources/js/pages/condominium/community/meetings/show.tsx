import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, FileText, Video, X } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatNumber } from '@/lib/format';
import { download } from '@/routes/condominium/community/documents';
import {
    call,
    cancel,
    close,
    edit,
    index,
    join,
    show,
} from '@/routes/condominium/community/meetings';
import {
    destroy as unmark,
    store as mark,
} from '@/routes/condominium/community/meetings/attendance';
import {
    create as createPoll,
    show as showPoll,
} from '@/routes/condominium/community/polls';
import type { MeetingAttendanceRow, MeetingDetail } from '@/types';

const TEXTAREA =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';

/**
 * MT1 (COM-04): una reunión. Los convocados entran con «Unirme» (queda su asistencia). Quien
 * administra la convoca, corrige la asistencia (presenciales, poderes), le suma votaciones y la
 * cierra con el acta, que queda en Documentos.
 */
export default function MeetingShow({ meeting }: { meeting: MeetingDetail }) {
    const { timezone } = useTenant();
    const errors = usePage().props.errors as Record<string, string>;

    return (
        <>
            <Head title={meeting.title} />

            <div className="max-w-3xl space-y-6 p-4">
                <div className="space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge
                            variant={
                                meeting.status === 'called'
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            {meeting.status_label}
                        </Badge>
                        <Badge variant="outline">
                            {meeting.audience_label}
                        </Badge>
                        <Badge variant="outline">
                            {meeting.modality_label}
                        </Badge>
                    </div>
                    <Heading
                        title={meeting.title}
                        description={[
                            meeting.starts_at
                                ? `${formatDateTime(meeting.starts_at, timezone)}, ${meeting.duration_minutes} minutos.`
                                : 'Sin fecha todavía.',
                            meeting.location
                                ? `Lugar: ${meeting.location}.`
                                : null,
                            meeting.quorum_percent
                                ? `Quórum: ${meeting.quorum_percent} % (${meeting.quorum_basis_label.toLowerCase()}).`
                                : null,
                        ]
                            .filter(Boolean)
                            .join(' ')}
                    />
                    <p className="text-sm text-muted-foreground">
                        {meeting.audience_description}
                    </p>
                </div>

                {errors.meeting && (
                    <p
                        role="alert"
                        className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                    >
                        {errors.meeting}
                    </p>
                )}

                <ManageBar meeting={meeting} />

                {meeting.status === 'called' && <JoinPanel meeting={meeting} />}

                {meeting.agenda.length > 0 && (
                    <section className="space-y-2" aria-labelledby="agenda">
                        <h2 id="agenda" className="text-lg font-semibold">
                            Orden del día
                        </h2>
                        <ol className="list-decimal space-y-1 pl-5">
                            {meeting.agenda.map((item, position) => (
                                <li key={position}>{item}</li>
                            ))}
                        </ol>
                    </section>
                )}

                {meeting.attendance && <Attendance meeting={meeting} />}

                <Polls meeting={meeting} />

                {meeting.can.close && <CloseForm meeting={meeting} />}

                {meeting.minutes !== null && (
                    <section className="space-y-3" aria-labelledby="minutes">
                        <h2 id="minutes" className="text-lg font-semibold">
                            Acta
                        </h2>
                        <p className="whitespace-pre-line">{meeting.minutes}</p>
                        {meeting.document_id !== null && (
                            <Button variant="outline" asChild>
                                <a href={download(meeting.document_id).url}>
                                    <FileText />
                                    Bajar el acta en PDF
                                </a>
                            </Button>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

function ManageBar({ meeting }: { meeting: MeetingDetail }) {
    const post = (url: string, question: string) => {
        if (confirm(question)) {
            router.post(url, {}, { preserveScroll: true });
        }
    };

    if (!meeting.can.update && !meeting.can.cancel) {
        return null;
    }

    return (
        <div className="flex flex-wrap gap-2 rounded-xl border bg-muted/30 p-3">
            {meeting.can.update && (
                <Button variant="outline" asChild>
                    <Link href={edit(meeting.id)}>Editar</Link>
                </Button>
            )}
            {meeting.can.call && (
                <Button
                    onClick={() =>
                        post(
                            call(meeting.id).url,
                            '¿Convocar la reunión? Les avisamos a los convocados.',
                        )
                    }
                >
                    Convocar y avisar
                </Button>
            )}
            {meeting.can.cancel && (
                <Button
                    variant="ghost"
                    onClick={() =>
                        post(
                            cancel(meeting.id).url,
                            meeting.status === 'called'
                                ? '¿Cancelar la reunión? Les avisamos a los convocados.'
                                : '¿Cancelar la reunión?',
                        )
                    }
                >
                    Cancelar reunión
                </Button>
            )}
        </div>
    );
}

function JoinPanel({ meeting }: { meeting: MeetingDetail }) {
    const virtual = meeting.modality !== 'in_person';
    const presentUnits = meeting.mine.units.filter((unit) => unit.present);

    return (
        <section
            className="space-y-3 rounded-xl border p-4"
            aria-labelledby="join"
        >
            <h2 id="join" className="flex items-center gap-2 font-semibold">
                <Video className="size-4" />
                {virtual ? 'Entrar a la reunión' : 'Reunión presencial'}
            </h2>

            {meeting.mine.present && (
                <p className="text-sm" data-present>
                    {presentUnits.length > 0
                        ? `Quedó tu asistencia: ${presentUnits.map((unit) => `vivienda ${unit.code}`).join(', ')}.`
                        : 'Quedó tu asistencia.'}
                </p>
            )}

            {!meeting.mine.invited && !meeting.can.attendance && (
                <p className="text-sm text-muted-foreground">
                    {meeting.audience === 'owners'
                        ? 'A esta asamblea se convoca a los propietarios.'
                        : 'A esta reunión se convoca a los residentes.'}
                </p>
            )}

            {virtual &&
                (meeting.joinable ? (
                    <Button onClick={() => router.post(join(meeting.id).url)}>
                        Unirme
                    </Button>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Se puede entrar desde media hora antes del inicio.
                    </p>
                ))}

            {!virtual && meeting.location && (
                <p className="text-sm text-muted-foreground">
                    Es en {meeting.location}. La asistencia la marca la
                    administración.
                </p>
            )}
        </section>
    );
}

function Attendance({ meeting }: { meeting: MeetingDetail }) {
    const attendance = meeting.attendance!;
    const byUnit = meeting.audience === 'owners';

    return (
        <section className="space-y-3" aria-labelledby="attendance">
            <h2 id="attendance" className="text-lg font-semibold">
                Asistencia ({attendance.present} de {attendance.eligible})
            </h2>
            <p className="text-sm text-muted-foreground" data-quorum>
                {byUnit
                    ? `${formatNumber(attendance.units_percent)} % de las viviendas` +
                      (attendance.aliquot_percent !== null
                          ? `, ${formatNumber(attendance.aliquot_percent)} % de la alícuota`
                          : '') +
                      '.'
                    : `${attendance.present} ${attendance.present === 1 ? 'persona' : 'personas'}.`}{' '}
                {attendance.quorum_reached === true && 'Hay quórum.'}
                {attendance.quorum_reached === false &&
                    'Todavía no hay quórum.'}
            </p>

            {attendance.list && (
                <ul className="divide-y rounded-xl border">
                    {attendance.list.map((row) => (
                        <AttendanceRow
                            key={row.key}
                            meeting={meeting}
                            row={row}
                        />
                    ))}
                </ul>
            )}
        </section>
    );
}

function AttendanceRow({
    meeting,
    row,
}: {
    meeting: MeetingDetail;
    row: MeetingAttendanceRow;
}) {
    const [kind, id] = row.key.split(':');
    const who = kind === 'unit' ? { unit_id: id } : { user_id: id };

    const present = (proxy: string | null) =>
        router.post(
            mark(meeting.id).url,
            { ...who, proxy },
            { preserveScroll: true },
        );

    const withProxy = () => {
        const name = prompt('¿A nombre de quién es el poder?', row.proxy ?? '');

        if (name !== null && name.trim() !== '') {
            present(name.trim());
        }
    };

    return (
        <li
            className="flex flex-wrap items-center justify-between gap-2 p-3"
            data-attendance={row.label}
            data-present={row.present}
        >
            <span className="flex items-center gap-2">
                {row.present ? (
                    <Check className="size-4 text-primary" />
                ) : (
                    <X className="size-4 text-muted-foreground" />
                )}
                <span className="font-medium">{row.label}</span>
                {row.present && (
                    <span className="text-sm text-muted-foreground">
                        {row.proxy
                            ? `con poder a ${row.proxy}`
                            : row.source === 'joined'
                              ? 'entró por la app'
                              : 'presente'}
                    </span>
                )}
            </span>
            <span className="flex gap-2">
                {!row.present && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => present(null)}
                    >
                        Presente
                    </Button>
                )}
                <Button size="sm" variant="ghost" onClick={withProxy}>
                    {row.proxy ? 'Cambiar poder' : 'Con poder'}
                </Button>
                {row.present && row.attendance_id !== null && (
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() =>
                            router.delete(
                                unmark([meeting.id, row.attendance_id!]).url,
                                { preserveScroll: true },
                            )
                        }
                    >
                        Sacar
                    </Button>
                )}
            </span>
        </li>
    );
}

function Polls({ meeting }: { meeting: MeetingDetail }) {
    if (meeting.polls.length === 0 && !meeting.can.create_poll) {
        return null;
    }

    return (
        <section className="space-y-3" aria-labelledby="polls">
            <h2 id="polls" className="text-lg font-semibold">
                Votaciones
            </h2>
            {meeting.polls.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Esta reunión no tiene votaciones.
                </p>
            ) : (
                <ul className="space-y-2">
                    {meeting.polls.map((poll) => (
                        <li key={poll.id}>
                            <Link
                                href={showPoll(poll.id)}
                                className="flex items-center justify-between gap-2 rounded-lg border p-3 hover:bg-muted/50"
                            >
                                <span>{poll.title}</span>
                                <Badge variant="outline">
                                    {poll.status_label}
                                </Badge>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
            {meeting.can.create_poll && (
                <Button variant="outline" size="sm" asChild>
                    <Link
                        href={createPoll({
                            query: { reunion: meeting.id },
                        })}
                    >
                        Nueva votación de la reunión
                    </Link>
                </Button>
            )}
        </section>
    );
}

function CloseForm({ meeting }: { meeting: MeetingDetail }) {
    const form = useForm({
        minutes: meeting.agenda
            .map((item, position) => `${position + 1}. ${item}\n`)
            .join('\n'),
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (
            confirm(
                '¿Cerrar la reunión con esta acta? Queda en Documentos, les avisamos a los convocados y ya no se cambia.',
            )
        ) {
            form.post(close(meeting.id).url, { preserveScroll: true });
        }
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-3 rounded-xl border p-4"
            aria-labelledby="close"
        >
            <h2 id="close" className="font-semibold">
                Cerrar con el acta
            </h2>
            <p className="text-sm text-muted-foreground">
                Escribí lo que se trató y lo que se acordó en cada punto. La
                asistencia y el resultado de las votaciones se suman solos.
            </p>
            <textarea
                aria-label="Acta"
                value={form.data.minutes}
                onChange={(event) =>
                    form.setData('minutes', event.target.value)
                }
                rows={10}
                className={TEXTAREA}
            />
            {form.errors.minutes && (
                <p className="text-sm text-destructive">
                    {form.errors.minutes}
                </p>
            )}
            <Button type="submit" disabled={form.processing}>
                Cerrar y generar el acta
            </Button>
        </form>
    );
}

MeetingShow.layout = (props: { meeting: MeetingDetail }) => ({
    breadcrumbs: [
        { title: 'Reuniones', href: index() },
        { title: props.meeting.title, href: show(props.meeting.id) },
    ],
});
