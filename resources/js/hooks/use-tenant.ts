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
    const feminine = isFeminine(unitLabel);

    return {
        tenant,
        unitLabel,
        unitLabelPlural,
        timezone: tenant?.timezone ?? DEFAULT_TIMEZONE,
        UnitLabel: capitalize(unitLabel),
        UnitLabelPlural: capitalize(unitLabelPlural),
        /** "Nueva vivienda", "Nuevo departamento". */
        newUnitLabel: `${feminine ? 'Nueva' : 'Nuevo'} ${unitLabel}`,
        /** "una vivienda", "un departamento". */
        aUnitLabel: `${feminine ? 'una' : 'un'} ${unitLabel}`,
        can: (permission: string) =>
            tenant?.permissions.includes(permission) ?? false,
        /** SP4: si el plan de la administradora tiene la función (p. ej. `utilities`). */
        hasFeature: (feature: string) =>
            tenant?.features.includes(feature) ?? false,
    };
}

function capitalize(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

/**
 * Si la etiqueta es femenina: vivienda, casa, oficina, unidad, habitación. Las que terminan en otra
 * letra (departamento, local, lote, piso) son masculinas.
 */
function isFeminine(label: string): boolean {
    return /(a|dad|ión)$/i.test(label.trim().split(/\s+/)[0] ?? '');
}
