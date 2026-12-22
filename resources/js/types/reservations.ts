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
} & AmenityPrices;

/** RP1: lo que cuesta un área, en centavos. */
export type AmenityPrices = {
    price: number;
    booking_amount: number;
    deposit: number;
    balance_due_days: number;
    refund_notice_days: number;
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
    status:
        | 'pending'
        | 'awaiting_payment'
        | 'approved'
        | 'rejected'
        | 'cancelled';
    status_label: string;
    note: string | null;
    requester: string | null;
    decision_note: string | null;
    /** RP1: montos en centavos, los de cuando se pidió. */
    price: number;
    booking_amount: number;
    deposit: number;
    amount_to_confirm: number;
    payment_confirmed_at: string | null;
    /** RP1: la administración la hizo sin cobro (una asamblea) en un área que se cobra. */
    no_charge: boolean;
    /** RP2: tiene cargos en la cuenta de la vivienda: se confirma sola al pagarse. */
    has_charges: boolean;
    /** RP3: ya cancelada, lo que quedó a favor para devolver y lo que se quedó el condominio. */
    refunded_amount: number;
    kept_amount: number;
    /** RP3: si se cancela ahora, cuánto se devuelve y cuánto se pierde. */
    cancel_preview?: { refund: number; kept: number; late: boolean } | null;
    /** RP4: después del uso, la garantía por cerrar, devuelta o retenida. */
    deposit_to_close: boolean;
    deposit_outcome: 'returned' | 'kept' | null;
    deposit_outcome_label: string | null;
    deposit_note: string | null;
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
    /** RP1: el área se cobra; la administración puede reservarla sin cobro. */
    charges: boolean;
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
