import { Link } from '@inertiajs/react';
import { index, list, summary } from '@/routes/condominium/billing/charges';
import { cn } from '@/lib/utils';

/** Pestañas de Cargos: el resumen por período y cuenta (F5), las generaciones (F2) y todos los cargos (F3). */
export function ChargesTabs({
    active,
}: {
    active: 'summary' | 'batches' | 'charges';
}) {
    const tabs = [
        { key: 'summary', label: 'Resumen', href: summary() },
        { key: 'batches', label: 'Generaciones', href: index() },
        { key: 'charges', label: 'Todos los cargos', href: list() },
    ] as const;

    return (
        <nav className="flex gap-1 border-b" aria-label="Vistas de cargos">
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
    );
}

/** Insignia del estado de un cargo. */
export function chargeStatusVariant(
    status: 'pending' | 'partial' | 'paid' | 'void',
): 'default' | 'secondary' | 'outline' {
    return status === 'void'
        ? 'outline'
        : status === 'paid'
          ? 'default'
          : 'secondary';
}
