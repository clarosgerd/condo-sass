/** VT1 (COM-03): una votación en el listado. */
export type PollSummary = {
    id: number;
    title: string;
    mode: 'units' | 'aliquot' | 'people';
    mode_label: string;
    status: 'draft' | 'open' | 'closed' | 'cancelled';
    status_label: string;
    closes_at: string | null;
    closed_at: string | null;
    /** Si al usuario le queda votar. */
    pending: boolean;
    quorum_reached: boolean | null;
};

export type PollResults = {
    options: {
        id: number;
        label: string;
        votes: number;
        weight: number;
        percent: number;
    }[];
    cast_count: number;
    cast_weight: number;
    participation: number;
    quorum_reached: boolean;
};

/** VT1: una votación con sus opciones, lo del usuario y, cerrada, el resultado. */
export type PollDetail = PollSummary & {
    description: string | null;
    mode_description: string;
    quorum_percent: number | null;
    options: { id: number; label: string }[];
    results: PollResults | null;
    eligible_count: number | null;
    /** MT1: la reunión en la que se vota. */
    meeting: { id: number; title: string } | null;
    mine: {
        units: { id: number; code: string; voted: boolean }[];
        person: { eligible: boolean; voted: boolean } | null;
    };
    /** Para quien administra: quién votó (nunca qué). */
    turnout: {
        cast: number;
        eligible: number | null;
        list: { label: string; voted: boolean }[];
    } | null;
    can: { update: boolean; open: boolean; close: boolean; cancel: boolean };
};

export type PollForm = {
    id: number;
    title: string;
    description: string | null;
    mode: string;
    quorum_percent: number | null;
    closes_at: string | null;
    options: string[];
    meeting_id: number | null;
};
