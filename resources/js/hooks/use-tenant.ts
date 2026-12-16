import { usePage } from '@inertiajs/react';
import { DEFAULT_TIMEZONE } from '@/lib/format';

/**
 * Condominio activo y ayudas para la interfaz: la etiqueta de la unidad ("vivienda",
 * "departamento"…) y si el usuario tiene un permiso en el condominio.
 */
export function useTenant() {
    const { tenant } = usePage().props;

    const unitLabel = tenant?.unitLabel ?? 'vivienda';
    const unitLabelPlural = tenant?.unitLabelPlural ?? 'viviendas';

    return {
        tenant,
        unitLabel,
        unitLabelPlural,
        timezone: tenant?.timezone ?? DEFAULT_TIMEZONE,
        UnitLabel: capitalize(unitLabel),
        UnitLabelPlural: capitalize(unitLabelPlural),
        can: (permission: string) =>
            tenant?.permissions.includes(permission) ?? false,
    };
}

function capitalize(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}
