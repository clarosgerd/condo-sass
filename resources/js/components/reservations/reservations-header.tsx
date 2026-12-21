import { Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { calendar, create, index } from '@/routes/condominium/reservations';

/** RS3: título, pestañas Calendario / Lista y el botón para reservar. */
export function ReservationsHeader({
    current,
    canManage,
    newQuery,
}: {
    current: 'calendar' | 'list';
    canManage: boolean;
    newQuery?: Record<string, string | number>;
}) {
    const tab = (key: 'calendar' | 'list', label: string, href: string) => (
        <Link
            href={href}
            aria-current={current === key ? 'page' : undefined}
            className={cn(
                'rounded-md px-3 py-1.5 text-sm font-medium',
                current === key
                    ? 'bg-background shadow-xs'
                    : 'text-muted-foreground hover:text-foreground',
            )}
        >
            {label}
        </Link>
    );

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    title="Reservas"
                    description="Pendientes y aprobadas ocupan el horario. Una cancelada lo deja libre."
                />
                {canManage && (
                    <Button asChild>
                        <Link href={create({ query: newQuery ?? {} })}>
                            Nueva reserva
                        </Link>
                    </Button>
                )}
            </div>
            <nav
                aria-label="Vistas de reservas"
                className="inline-flex gap-1 rounded-lg bg-muted p-1"
            >
                {tab('calendar', 'Calendario', calendar().url)}
                {tab('list', 'Lista', index().url)}
            </nav>
        </div>
    );
}
