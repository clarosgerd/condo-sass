import { Head, Link, router } from '@inertiajs/react';
import { Settings2 } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatTime } from '@/lib/format';
import { index, setup } from '@/routes/condominium/access/rounds';

type Round = {
    schedule: string;
    start: string;
    end: string;
    status: 'complete' | 'incomplete' | 'missed' | 'in_progress' | 'upcoming';
    status_label: string;
    expected: number;
    done: number;
    missing: string[];
};

type Scan = {
    id: number;
    at: string;
    checkpoint: string;
    guard: string | null;
    latitude: string | null;
    longitude: string | null;
    accuracy_m: number | null;
    offline: boolean;
};

const VARIANT: Record<
    Round['status'],
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    complete: 'default',
    incomplete: 'secondary',
    missed: 'destructive',
    in_progress: 'outline',
    upcoming: 'outline',
};

/**
 * RD1 (ACC-17): cómo quedó cada vuelta de las rondas de un día y por dónde pasaron los guardias.
 */
export default function RoundsIndex({
    rounds,
    scans,
    date,
    today,
    can_manage,
}: {
    rounds: Round[];
    scans: Scan[];
    date: string;
    today: string;
    can_manage: boolean;
}) {
    const { timezone } = useTenant();
    const go = (value: string) =>
        value !== '' &&
        router.get(
            index({ query: { date: value } }).url,
            {},
            {
                preserveScroll: true,
            },
        );

    return (
        <>
            <Head title="Rondas" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Rondas"
                        description="Cada vuelta de las rondas programadas: completa, incompleta o no hecha. Si una no se hizo, le llega un aviso a la administración."
                    />
                    {can_manage && (
                        <Button variant="outline" asChild>
                            <Link href={setup()}>
                                <Settings2 />
                                Puntos y horarios
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="flex items-center gap-2">
                    <label htmlFor="date" className="text-sm">
                        Día
                    </label>
                    <Input
                        id="date"
                        type="date"
                        className="w-44"
                        value={date}
                        max={today}
                        onChange={(event) => go(event.target.value)}
                    />
                </div>

                <section className="space-y-2">
                    <h2 className="text-sm font-medium">Vueltas</h2>
                    {rounds.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Ese día no hay rondas programadas.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {rounds.map((round) => (
                                <li
                                    key={`${round.schedule}-${round.start}`}
                                    className="flex flex-wrap items-center justify-between gap-3 p-3 text-sm"
                                >
                                    <div>
                                        <div className="font-medium">
                                            {round.schedule} ·{' '}
                                            {formatTime(round.start, timezone)}–
                                            {formatTime(round.end, timezone)}
                                        </div>
                                        {round.missing.length > 0 &&
                                            round.status !== 'upcoming' && (
                                                <div className="text-muted-foreground">
                                                    Faltó:{' '}
                                                    {round.missing.join(', ')}
                                                </div>
                                            )}
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <span className="text-muted-foreground tabular-nums">
                                            {round.done}/{round.expected}
                                        </span>
                                        <Badge variant={VARIANT[round.status]}>
                                            {round.status_label}
                                        </Badge>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-2">
                    <h2 className="text-sm font-medium">Pasadas</h2>
                    {scans.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nadie escaneó un punto ese día.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {scans.map((scan) => (
                                <li
                                    key={scan.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-3 text-sm"
                                >
                                    <span>
                                        <span className="tabular-nums">
                                            {formatTime(scan.at, timezone)}
                                        </span>{' '}
                                        · {scan.checkpoint}
                                        {scan.guard && (
                                            <span className="text-muted-foreground">
                                                {' '}
                                                · {scan.guard}
                                            </span>
                                        )}
                                        {scan.offline && (
                                            <span className="text-muted-foreground">
                                                {' '}
                                                · sin conexión
                                            </span>
                                        )}
                                    </span>
                                    {scan.latitude && scan.longitude ? (
                                        <a
                                            href={`https://www.openstreetmap.org/?mlat=${scan.latitude}&mlon=${scan.longitude}#map=19/${scan.latitude}/${scan.longitude}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-muted-foreground underline"
                                        >
                                            Ver en el mapa
                                            {scan.accuracy_m !== null &&
                                                ` (±${scan.accuracy_m} m)`}
                                        </a>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            Sin GPS
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

RoundsIndex.layout = {
    breadcrumbs: [{ title: 'Rondas', href: index() }],
};
