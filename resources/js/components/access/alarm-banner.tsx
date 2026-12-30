import { Link, router } from '@inertiajs/react';
import { Siren } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTenant } from '@/hooks/use-tenant';
import { formatTime } from '@/lib/format';
import { index, open } from '@/routes/condominium/access/alarms';
import type { OpenAlarms } from '@/types';

const EVERY = 15000;

/**
 * AL1 (ACC-18): el aviso en pantalla para portería y la administración, en todas las páginas. Se
 * consulta cada 15 segundos y después de cada visita: si el push no llega o la cola se atrasa,
 * igual se ve.
 */
export function AlarmBanner() {
    const { can, timezone } = useTenant();
    const watching = can('alarms.respond');
    const [alarms, setAlarms] = useState<OpenAlarms | null>(null);

    useEffect(() => {
        if (!watching) {
            return;
        }

        let stopped = false;
        const check = async () => {
            try {
                const response = await fetch(open().url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });

                if (response.ok && !stopped) {
                    setAlarms((await response.json()) as OpenAlarms);
                }
            } catch {
                // Sin conexión: se vuelve a probar en la próxima vuelta.
            }
        };

        void check();
        const timer = window.setInterval(() => void check(), EVERY);
        // También después de cada visita: al tomar o cerrar una, el aviso cambia en el momento.
        const off = router.on('success', () => void check());

        return () => {
            stopped = true;
            window.clearInterval(timer);
            off();
        };
    }, [watching]);

    useEffect(() => {
        if (!alarms || alarms.active === 0) {
            return;
        }

        const title = document.title;
        document.title = `🚨 ${title}`;

        return () => {
            document.title = title;
        };
    }, [alarms]);

    if (!watching || !alarms || alarms.count === 0 || !alarms.latest) {
        return null;
    }

    const latest = alarms.latest;
    const urgent = alarms.active > 0;

    return (
        <Link
            href={index()}
            data-alarm-banner={urgent ? 'active' : 'attended'}
            role="alert"
            className={`mx-4 mt-2 flex items-center gap-3 rounded-lg px-4 py-3 font-medium ${urgent ? 'animate-pulse bg-destructive text-white' : 'bg-amber-100 text-amber-950 dark:bg-amber-900 dark:text-amber-50'}`}
        >
            <Siren className="size-5 shrink-0" />
            <span>
                {urgent
                    ? `Alarma: ${latest.type_label} en ${latest.unit ?? 'sin vivienda'}, a las ${formatTime(latest.created_at, timezone)}`
                    : `${alarms.count === 1 ? 'Una alarma en atención' : `${alarms.count} alarmas en atención`}`}
                {alarms.count > 1 && urgent
                    ? ` (y ${alarms.count - 1} más)`
                    : ''}
                . Ver alarmas
            </span>
        </Link>
    );
}
