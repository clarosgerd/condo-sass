/** MT1 (COM-04): una reunión en el listado. */
export type MeetingSummary = {
    id: number;
    title: string;
    audience: 'owners' | 'residents';
    audience_label: string;
    modality: 'virtual' | 'in_person' | 'hybrid';
    modality_label: string;
    status: 'draft' | 'called' | 'closed' | 'cancelled';
    status_label: string;
    starts_at: string | null;
    ends_at: string | null;
    location: string | null;
    /** Si al usuario lo convocan. */
    invited: boolean;
    /** Si ahora puede entrar con «Unirme». */
    joinable: boolean;
};

export type MeetingAttendanceRow = {
    key: string;
    label: string;
    present: boolean;
    source: 'joined' | 'manual' | null;
    proxy: string | null;
    attendance_id: number | null;
};

/** MT1: una reunión con su orden del día, asistencia, votaciones y, cerrada, el acta. */
export type MeetingDetail = MeetingSummary & {
    audience_description: string;
    duration_minutes: number;
    agenda: string[];
    quorum_percent: number | null;
    quorum_basis: 'units' | 'aliquot';
    quorum_basis_label: string;
    mine: {
        invited: boolean;
        units: { id: number; code: string; present: boolean }[];
        present: boolean;
    };
    attendance: {
        present: number;
        eligible: number;
        units_percent: number;
        aliquot_percent: number | null;
        quorum_reached: boolean | null;
        /** Solo para quien administra, mientras está convocada. */
        list: MeetingAttendanceRow[] | null;
    } | null;
    polls: {
        id: number;
        title: string;
        status: string;
        status_label: string;
    }[];
    minutes: string | null;
    document_id: number | null;
    can: {
        update: boolean;
        call: boolean;
        cancel: boolean;
        close: boolean;
        attendance: boolean;
        create_poll: boolean;
    };
};

export type MeetingForm = {
    id: number;
    status: string;
    title: string;
    agenda: string | null;
    audience: string;
    modality: string;
    starts_at: string | null;
    duration_minutes: number;
    location: string | null;
    link: string | null;
    quorum_basis: string;
    quorum_percent: number | null;
};
