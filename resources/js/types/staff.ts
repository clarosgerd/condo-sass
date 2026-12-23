/** PE1: una opción de enum (puesto, tipo de documento). */
export type StaffOption = { value: string; label: string };

/** PE1: los límites de los archivos del personal. */
export type StaffFileLimits = {
    photo_mimes: string;
    photo_max_kb: number;
    document_mimes: string;
    document_max_kb: number;
};

/** PE1: la ficha de una persona del personal. */
export type StaffMember = {
    id: number;
    name: string;
    document_number: string | null;
    phone: string | null;
    position: string;
    position_label: string;
    hired_on: string | null;
    is_active: boolean;
    notes: string | null;
    photo_url: string | null;
};

/** PE2: el turno tipo de una asignación. */
export type StaffShift = {
    id: number;
    days: number[];
    starts_at: string;
    ends_at: string;
    overnight: boolean;
    tolerance_minutes: number;
};
