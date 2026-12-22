/**
 * D2: formatos de Bolivia (es-BO) para fechas, números y dinero. Toda fecha o número que se
 * muestra pasa por acá, no por toLocale… sueltos.
 */

export const LOCALE = 'es-BO';

/** Zona por defecto si no se conoce la del condominio. */
export const DEFAULT_TIMEZONE = 'America/La_Paz';

const DATE_ONLY = /^\d{4}-\d{2}-\d{2}$/;

/**
 * Fecha como DD/MM/AAAA. Una fecha sin hora (AAAA-MM-DD) se muestra tal cual, sin correrla por
 * la zona; un instante (ISO con zona) se muestra en la zona indicada.
 */
export function formatDate(
    value: string | Date | null | undefined,
    timeZone: string = DEFAULT_TIMEZONE,
): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    const dateOnly = typeof value === 'string' && DATE_ONLY.test(value);
    const date = dateOnly ? new Date(`${value}T00:00:00Z`) : new Date(value);

    return new Intl.DateTimeFormat(LOCALE, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: dateOnly ? 'UTC' : timeZone,
    }).format(date);
}

/** "2026-12-16" → "miércoles 16 de diciembre". Es un día, sin zona horaria. */
export function formatLongDay(value: string): string {
    if (value === '') {
        return '';
    }

    return new Intl.DateTimeFormat(LOCALE, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        timeZone: 'UTC',
    })
        .format(new Date(`${value}T00:00:00Z`))
        .replace(',', '');
}

/** Fecha y hora (24 h) en la zona indicada: 15/12/2026 23:00. */
export function formatDateTime(
    value: string | Date | null | undefined,
    timeZone: string = DEFAULT_TIMEZONE,
): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    const parts = new Intl.DateTimeFormat(LOCALE, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone,
    }).formatToParts(new Date(value));
    const part = (type: Intl.DateTimeFormatPartTypes) =>
        parts.find((p) => p.type === type)?.value ?? '';

    return `${part('day')}/${part('month')}/${part('year')} ${part('hour')}:${part('minute')}`;
}

/** Solo la hora (24 h) en la zona indicada: 23:00. */
export function formatTime(
    value: string | Date | null | undefined,
    timeZone: string = DEFAULT_TIMEZONE,
): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    const parts = new Intl.DateTimeFormat(LOCALE, {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone,
    }).formatToParts(new Date(value));
    const part = (type: Intl.DateTimeFormatPartTypes) =>
        parts.find((p) => p.type === type)?.value ?? '';

    return `${part('hour')}:${part('minute')}`;
}

/** Número con separadores de Bolivia: 1.234.567,5. Acepta los decimales que manda el servidor ("1.25000"). */
export function formatNumber(
    value: number | string | null | undefined,
    maximumFractionDigits = 2,
): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    const number = typeof value === 'string' ? Number(value) : value;

    if (Number.isNaN(number)) {
        return String(value);
    }

    return new Intl.NumberFormat(LOCALE, {
        maximumFractionDigits,
        useGrouping: 'always',
    }).format(number);
}

/**
 * Dinero en unidad menor (centavos), como se guarda: 836000 → "Bs. 8.360,00". Para el boliviano
 * se usa "Bs." (Intl da "Bs").
 */
export function formatMoney(
    minor: number | null | undefined,
    currency = 'BOB',
): string {
    if (minor === null || minor === undefined) {
        return '—';
    }

    const parts = new Intl.NumberFormat(LOCALE, {
        style: 'currency',
        currency,
        useGrouping: 'always',
    }).formatToParts(minor / 100);

    return parts
        .map((part) =>
            part.type === 'currency' && currency === 'BOB'
                ? 'Bs.'
                : part.type === 'literal'
                  ? ' '
                  : part.value,
        )
        .join('');
}

/** Qué parte de un total es un monto, con un decimal: 45,6 %. Un total de 0 da 0 %. */
export function formatPercent(part: number, whole: number): string {
    return `${formatNumber(whole > 0 ? (part / whole) * 100 : 0, 1)} %`;
}

/** I3: tamaño de un archivo, "1,2 MB" o "340 KB". */
export function formatFileSize(bytes: number): string {
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toLocaleString('es-BO', { maximumFractionDigits: 1 })} MB`;
    }

    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

const WEEKDAYS: Record<string, number> = {
    Mon: 1,
    Tue: 2,
    Wed: 3,
    Thu: 4,
    Fri: 5,
    Sat: 6,
    Sun: 7,
};

/** Z4: día ISO (1 = lunes) y hora HH:MM de un instante en esa zona, para comparar horarios. */
export function localDayAndTime(
    at: Date,
    timezone: string,
): { day: number; time: string } {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone: timezone,
        weekday: 'short',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(at);
    const part = (type: string) =>
        parts.find((item) => item.type === type)?.value ?? '';

    return {
        day: WEEKDAYS[part('weekday')] ?? 0,
        time: `${part('hour')}:${part('minute')}`,
    };
}

/** RS3: "2026-12-01" → "diciembre de 2026". Es un día, sin zona horaria. */
export function formatMonthYear(value: string): string {
    return new Intl.DateTimeFormat(LOCALE, {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${value}T00:00:00Z`));
}

/** RS3: "2026-12-21" → "lun 21". Es un día, sin zona horaria. */
export function formatShortDay(value: string): string {
    return new Intl.DateTimeFormat(LOCALE, {
        weekday: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    })
        .format(new Date(`${value}T00:00:00Z`))
        .replace(/[.,]/g, '');
}

/** RE3: "2026-12-01" → "dic". Es un día, sin zona horaria. */
export function formatShortMonth(value: string): string {
    return new Intl.DateTimeFormat(LOCALE, { month: 'short', timeZone: 'UTC' })
        .format(new Date(`${value}T00:00:00Z`))
        .replace('.', '');
}
