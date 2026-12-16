export type OrganizationStatus = 'active' | 'suspended';

export type Organization = {
    id: number;
    name: string;
    country: string;
    plan: string | null;
    contact_email: string | null;
    status: OrganizationStatus;
};

export type Condominium = {
    id: number;
    name: string;
    country: string;
    currency: string;
    timezone: string;
    unit_label: string;
    address: string | null;
};

export type CondominiumOptions = {
    currencies: string[];
    unit_labels: string[];
    timezones: string[];
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type Option = { value: string; label: string };

export type Unit = {
    id: number;
    code: string;
    block: string | null;
    floor: string | null;
    type: string;
    type_label: string;
    aliquot: string | null;
    area_m2: string | null;
    is_active: boolean;
    is_administration: boolean;
};

export type Resident = {
    id: number;
    name: string;
    email: string;
    relation: string;
    relation_label: string;
    is_primary: boolean;
    is_billing_contact: boolean;
    since: string | null;
    until: string | null;
};

export type ImportResult = {
    units_created: number;
    units_updated: number;
    residents_added: number;
    residents_updated: number;
    rows_imported: number;
    rows_failed: number;
    /** Id del reporte de errores para bajar en Excel; null si no hubo errores. */
    report: string | null;
    errors: { row: number; code: string | null; messages: string[] }[];
};
