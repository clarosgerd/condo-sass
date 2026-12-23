import { WEEK_DAYS } from '@/lib/reservations';

/** PE2: [1, 2, 3, 4, 5] → "Lun a Vie"; [6] → "Sáb"; [1, 3, 5] → "Lun, Mié, Vie". */
export function formatShiftDays(days: number[]): string {
    const sorted = [...days].sort((a, b) => a - b);
    const label = (day: number) =>
        WEEK_DAYS.find((option) => option.value === day)?.label ?? String(day);
    const consecutive = sorted.every(
        (day, index) => index === 0 || day === sorted[index - 1] + 1,
    );

    if (sorted.length >= 3 && consecutive) {
        return `${label(sorted[0])} a ${label(sorted[sorted.length - 1])}`;
    }

    return sorted.map(label).join(', ');
}

/** PE2: "22:00 a 06:00 (+1)" cuando cruza la medianoche. */
export function formatShiftHours(shift: {
    starts_at: string;
    ends_at: string;
    overnight: boolean;
}): string {
    return `${shift.starts_at} a ${shift.ends_at}${shift.overnight ? ' (+1)' : ''}`;
}

/** PE3: 425 → "7 h 05 min". */
export function formatWorked(minutes: number): string {
    return `${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')} min`;
}

/** PE4: lo que cuenta el reporte de asistencia, por persona, puesto o condominio. */
export type AttendanceCounts = {
    shifts: number;
    covered: number;
    present: number;
    late: number;
    absent: number;
    excused: number;
    early: number;
    late_minutes: number;
    worked_minutes: number;
};

/** PE4: el porcentaje cubierto, sin decimales; null si no hubo turnos. */
export function coverage(counts: {
    shifts: number;
    covered: number;
}): number | null {
    return counts.shifts === 0
        ? null
        : Math.round((counts.covered / counts.shifts) * 100);
}
