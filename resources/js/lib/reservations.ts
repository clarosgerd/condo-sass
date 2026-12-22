import { formatMoney } from '@/lib/format';
import type { AmenityPrices } from '@/types';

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
export function rulesOf(
    amenity: {
        min_minutes: number;
        max_minutes: number;
        min_notice_hours: number;
        max_advance_days: number;
        monthly_limit: number | null;
        requires_approval: boolean;
    } & AmenityPrices,
): string[] {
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

    const paid = amenity.price > 0 || amenity.deposit > 0;
    rules.push(
        amenity.requires_approval
            ? 'La administración aprueba cada pedido'
            : paid
              ? 'Se confirma cuando la administración recibe el pago'
              : 'Se confirma al reservar',
    );

    return rules;
}

/**
 * RP1: lo que cuesta un área, en frases cortas. Vacío si es gratis. La garantía se paga con el saldo;
 * si el uso es gratis, al reservar.
 */
export function costOf(amenity: AmenityPrices): string[] {
    const lines: string[] = [];
    const due =
        amenity.balance_due_days > 0
            ? `${amenity.balance_due_days} ${amenity.balance_due_days === 1 ? 'día' : 'días'} antes del uso`
            : 'antes del uso';

    if (amenity.price > 0) {
        lines.push(
            amenity.booking_amount >= amenity.price
                ? `Uso ${formatMoney(amenity.price)}, se paga al reservar`
                : `Uso ${formatMoney(amenity.price)}: ${formatMoney(amenity.booking_amount)} al reservar y el saldo ${due}`,
        );
    }

    if (amenity.deposit > 0) {
        lines.push(
            `Garantía ${formatMoney(amenity.deposit)}, ${amenity.price > 0 ? `se paga ${due}` : 'se paga al reservar'} y se devuelve si el área queda bien`,
        );
    }

    if (amenity.price > 0) {
        lines.push(
            amenity.refund_notice_days > 0
                ? `Si cancelás con ${amenity.refund_notice_days} ${amenity.refund_notice_days === 1 ? 'día' : 'días'} de anticipación, se devuelve la reserva`
                : 'Si cancelás antes del uso, se devuelve la reserva',
        );
    }

    return lines;
}
