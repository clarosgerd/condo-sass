import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { create, index, show } from '@/routes/condominium/community/meetings';
import type { MeetingSummary } from '@/types';

/**
 * MT1 (COM-04): las reuniones. Primero las convocadas (la más cercana arriba), después los
 * borradores (solo quien administra) y las que tienen acta.
 */
export default function MeetingsIndex({
    meetings,
    can,
}: {
    meetings: MeetingSummary[];
    can: { create: boolean };
}) {
    const { timezone } = useTenant();

    return (
        <>
            <Head title="Reuniones" />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Reuniones"
                        description="Asambleas y reuniones del condominio. Las virtuales se abren con «Unirme», que registra tu asistencia."
                    />
                    {can.create && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nueva reunión
                            </Link>
                        </Button>
                    )}
                </div>

                {meetings.length === 0 ? (
                    <p className="text-muted-foreground">
                        Todavía no hay reuniones.
                    </p>
                ) : (
                    <ul className="space-y-3">
                        {meetings.map((meeting) => (
                            <li key={meeting.id} data-meeting={meeting.status}>
                                <Link
                                    href={show(meeting.id)}
                                    className="flex flex-col gap-2 rounded-xl border p-4 transition hover:bg-muted/50"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-semibold">
                                            {meeting.title}
                                        </span>
                                        <Badge
                                            variant={
                                                meeting.status === 'called'
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                        >
                                            {meeting.status_label}
                                        </Badge>
                                        {meeting.joinable && (
                                            <Badge variant="destructive">
                                                Ahora
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {[
                                            meeting.audience_label,
                                            meeting.modality_label,
                                            meeting.starts_at
                                                ? formatDateTime(
                                                      meeting.starts_at,
                                                      timezone,
                                                  )
                                                : 'sin fecha',
                                            meeting.status === 'called' &&
                                            !meeting.invited
                                                ? 'no te convocan'
                                                : null,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

MeetingsIndex.layout = {
    breadcrumbs: [{ title: 'Reuniones', href: index() }],
};
