import { Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { board, create, index } from '@/routes/condominium/tasks';
import { index as recurring } from '@/routes/condominium/tasks/recurring';
import { index as requests } from '@/routes/condominium/tasks/requests';

/** Título y pestañas de Tareas: el tablero (R3), la lista (R2), las solicitudes (T2) y las recurrentes (RC1). */
export function TasksHeader({
    active,
    pending,
    can,
}: {
    active: 'board' | 'list' | 'requests' | 'recurring';
    /** Solicitudes sin responder. */
    pending: number;
    can: { view_all: boolean; create: boolean };
}) {
    const tabs = [
        { key: 'board', label: 'Tablero', href: board() },
        { key: 'list', label: 'Lista', href: index() },
        ...(can.view_all
            ? [
                  {
                      key: 'requests',
                      label:
                          pending > 0
                              ? `Solicitudes (${pending})`
                              : 'Solicitudes',
                      href: requests(),
                  },
                  {
                      key: 'recurring',
                      label: 'Recurrentes',
                      href: recurring(),
                  },
              ]
            : []),
    ];

    return (
        <>
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    title="Tareas"
                    description={
                        can.view_all
                            ? 'Lo que hay que arreglar o atender en el condominio, quién lo tiene y para cuándo.'
                            : 'Las tareas que tenés asignadas. Avisá en qué está cada una.'
                    }
                />
                {can.create && (
                    <Button asChild>
                        <Link href={create()}>Nueva tarea</Link>
                    </Button>
                )}
            </div>

            <nav className="flex gap-1 border-b" aria-label="Vistas de tareas">
                {tabs.map((tab) => (
                    <Link
                        key={tab.key}
                        href={tab.href}
                        className={cn(
                            '-mb-px border-b-2 px-3 py-2 text-sm',
                            active === tab.key
                                ? 'border-primary font-medium'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                        aria-current={active === tab.key ? 'page' : undefined}
                    >
                        {tab.label}
                    </Link>
                ))}
            </nav>
        </>
    );
}
