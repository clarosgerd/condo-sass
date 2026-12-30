import { useTenant } from '@/hooks/use-tenant';

/**
 * SP3 (doc 22): en la administradora Demo, un aviso fijo de que lo que se cargue se borra el 1.º de
 * cada mes, cuando vuelven los datos de ejemplo.
 */
export function DemoBanner() {
    const { tenant } = useTenant();

    if (!tenant?.isDemo) {
        return null;
    }

    return (
        <div
            role="note"
            className="border-b bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
        >
            Estás en la demo. Lo que cargues se borra el 1.º de cada mes, cuando
            vuelven los datos de ejemplo.
        </div>
    );
}
