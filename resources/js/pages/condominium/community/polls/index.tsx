import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { create, index, show } from '@/routes/condominium/community/polls';
import type { PollSummary } from '@/types';

/**
 * VT1 (COM-03): las votaciones. Primero las abiertas (las que cierran antes arriba), después los
 * borradores (solo quien administra) y las cerradas.
 */
export default function PollsIndex({
    polls,
    can,
}: {
    polls: PollSummary[];
    can: { create: boolean };
}) {
    const { timezone } = useTenant();

    return (
        <>
            <Head title="Votaciones" />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Votaciones"
                        description="El voto es secreto. El resultado se ve al cerrar."
                    />
                    {can.create && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nueva votación
                            </Link>
                        </Button>
                    )}
                </div>

                {polls.length === 0 ? (
                    <p className="text-muted-foreground">
                        Todavía no hay votaciones.
                    </p>
                ) : (
                    <ul className="space-y-3">
                        {polls.map((poll) => (
                            <li key={poll.id} data-poll={poll.status}>
                                <Link
                                    href={show(poll.id)}
                                    className="flex flex-col gap-2 rounded-xl border p-4 transition hover:bg-muted/50"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-semibold">
                                            {poll.title}
                                        </span>
                                        <Badge
                                            variant={
                                                poll.status === 'open'
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                        >
                                            {poll.status_label}
                                        </Badge>
                                        {poll.pending && (
                                            <Badge variant="destructive">
                                                Te falta votar
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {[
                                            poll.mode_label,
                                            poll.status === 'open' &&
                                            poll.closes_at
                                                ? `cierra ${formatDateTime(poll.closes_at, timezone)}`
                                                : null,
                                            poll.status === 'closed' &&
                                            poll.closed_at
                                                ? `cerró ${formatDateTime(poll.closed_at, timezone)}`
                                                : null,
                                            poll.quorum_reached === false
                                                ? 'sin quórum'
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

PollsIndex.layout = {
    breadcrumbs: [{ title: 'Votaciones', href: index() }],
};
