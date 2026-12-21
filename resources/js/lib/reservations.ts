/** RS1: textos comunes de las reservas. */

export const WEEK_DAYS: { value: number; label: string }[] = [
    { value: 1, label: 'Lun' },
    { value: 2, label: 'Mar' },
    { value: 3, label: 'Mié' },
    { value: 4, label: 'Jue' },
    { value: 5, label: 'Vie' },
    { value: 6, label: 'Sáb' },
    { value: 7, label: 'Dom' },
];

/** 90 → "1 h 30 min"; 60 → "1 h"; 45 → "45 min". */
export function durationLabel(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    if (hours === 0) {
        return `${rest} min`;
    }

    return rest === 0 ? `${hours} h` : `${hours} h ${rest} min`;
}

/** RS4: las reglas de un área en frases cortas, para el residente antes de pedir. */
export function rulesOf(amenity: {
    min_minutes: number;
    max_minutes: number;
    min_notice_hours: number;
    max_advance_days: number;
    monthly_limit: number | null;
    requires_approval: boolean;
}): string[] {
    const rules = [
        amenity.min_minutes === amenity.max_minutes
            ? `Turnos de ${durationLabel(amenity.min_minutes)}`
            : `De ${durationLabel(amenity.min_minutes)} a ${durationLabel(amenity.max_minutes)}`,
    ];

    if (amenity.min_notice_hours > 0) {
        rules.push(`Con ${amenity.min_notice_hours} h de anticipación`);
    }

    rules.push(`Hasta ${amenity.max_advance_days} días antes`);

    if (amenity.monthly_limit !== null) {
        rules.push(
            amenity.monthly_limit === 1
                ? '1 reserva por mes por vivienda'
                : `${amenity.monthly_limit} reservas por mes por vivienda`,
        );
    }

    rules.push(
        amenity.requires_approval
            ? 'La administración aprueba cada pedido'
            : 'Se confirma al reservar',
    );

    return rules;
}
