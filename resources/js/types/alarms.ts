/** AL1 (ACC-18): una alarma de un residente. */
export type AlarmStatus = 'active' | 'attended' | 'closed' | 'cancelled';

export type Alarm = {
    id: number;
    type: string;
    type_label: string;
    status: AlarmStatus;
    status_label: string;
    is_open: boolean;
    note: string | null;
    unit: string | null;
    /** Quien la activó: solo para portería y la administración. */
    user: string | null;
    created_at: string | null;
    attended_at: string | null;
    attendant: string | null;
    closed_at: string | null;
    closer: string | null;
    resolution: string | null;
    cancelled_at: string | null;
};

/** Lo que consulta el aviso en pantalla. */
export type OpenAlarms = {
    count: number;
    /** Las que nadie tomó todavía. */
    active: number;
    latest: Alarm | null;
};
