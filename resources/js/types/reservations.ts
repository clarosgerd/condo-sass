/** RS1: un área común con sus reglas. Las horas van en la hora del condominio (HH:MM). */
export type Amenity = {
    id: number;
    name: string;
    description: string | null;
    photo_url: string | null;
    is_active: boolean;
    days: number[];
    opens_at: string | null;
    closes_at: string | null;
    min_minutes: number;
    max_minutes: number;
    min_notice_hours: number;
    max_advance_days: number;
    monthly_limit: number | null;
    requires_approval: boolean;
    schedule: string;
};

/** RS2: una reserva. date/start/end ya vienen en la hora del condominio. */
export type Reservation = {
    id: number;
    amenity_id: number;
    amenity: string;
    unit_id: number;
    unit: string;
    date: string;
    start: string;
    end: string;
    starts_at: string;
    ends_at: string;
    status: 'pending' | 'approved' | 'rejected' | 'cancelled';
    status_label: string;
    note: string | null;
    requester: string | null;
    decision_note: string | null;
};

/** RS2: un bloqueo. Sin start/end es de días enteros, de from a to inclusive. */
export type AmenityBlock = {
    id: number;
    from: string;
    to: string;
    start: string | null;
    end: string | null;
    reason: string;
};

export type AmenityOption = {
    id: number;
    name: string;
    schedule: string;
    min_minutes: number;
    max_minutes: number;
};

/** RS3: un tramo de reserva o bloqueo dentro de un día, en la hora del condominio ("24:00" = medianoche). */
export type CalendarItem = {
    kind: 'reservation' | 'block';
    id: number;
    date: string;
    start: string;
    end: string;
    label: string;
    status: Reservation['status'] | null;
    detail: string | null;
};

export type ReservationCalendar = {
    view: 'day' | 'week' | 'month';
    date: string;
    today: string;
    prev: string;
    next: string;
    days: { date: string; in_range: boolean }[];
    hours: { from: number; to: number };
    items: CalendarItem[];
};

export type CalendarAmenity = {
    id: number;
    name: string;
    is_active: boolean;
    schedule: string;
    photo_url: string | null;
};

/** RS4: una reserva de las viviendas del residente, con si la puede cancelar él. */
export type MyReservation = Reservation & { can_cancel: boolean };

/** RS4: un horario ocupado del día, sin vivienda ni nota ("24:00" = medianoche). */
export type BusySlot = {
    start: string;
    end: string;
    kind: 'reservation' | 'block';
};
