export type OrganizationStatus =
    | 'active'
    | 'suspended'
    | 'pending'
    | 'rejected';

export type Organization = {
    id: number;
    name: string;
    country: string;
    plan_id: number | null;
    plan: string | null;
    contact_email: string | null;
    phone?: string | null;
    tax_id?: string | null;
    status: OrganizationStatus;
    reject_reason?: string | null;
    /** PL2: porcentaje propio del cobro por uso; vacío toma el del plan. */
    usage_rate_input?: string;
    plan_usage_rate?: string | null;
};

/** D8: plan de la plataforma por cantidad de viviendas. */
export type Plan = {
    id: number;
    name: string;
    max_units: number | null;
    /** SP1: desde cuántas viviendas corresponde; solo informa. */
    min_units: number | null;
    monthly_price: { amount: number; currency: string } | null;
    monthly_price_input: string;
    /** SP1: precio por vivienda facturable al mes. */
    unit_price: { amount: number; currency: string } | null;
    unit_price_input: string;
    /** PL2/SP1: porcentaje del cobro por uso (1 % a 3 %), como "3 %". */
    usage_rate: string;
    usage_rate_input: string;
    /** SP1: funciones del plan, por ejemplo "utilities". */
    features: string[];
    /** SP1: el plan de la administradora Demo, sin cobro. */
    is_demo: boolean;
    is_active: boolean;
};

/** PL2: una línea de un cobro mensual de la plataforma. */
export type SubscriptionChargeLine = {
    description: string;
    detail: string | null;
    amount: string;
};

export type PlanOption = Pick<Plan, 'id' | 'name' | 'max_units' | 'is_active'>;

/** D8: viviendas facturables frente al tope del plan. */
export type PlanUsage = {
    units_count: number;
    max_units: number | null;
    exceeds_plan: boolean;
};

export type PlanNotice = { plan: string; units: number; max_units: number };

export type Condominium = {
    id: number;
    name: string;
    country: string;
    currency: string;
    timezone: string;
    unit_label: string;
    address: string | null;
    city: string | null;
};

export type CondominiumOptions = {
    currencies: string[];
    unit_labels: string[];
    timezones: string[];
    departments: { value: string; label: string }[];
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
    /** WP1: con el código de país. */
    phone: string | null;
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
    errors: ImportRowError[];
};

/** Fila que no se importó (C5, E2). */
export type ImportRowError = {
    row: number;
    code: string | null;
    messages: string[];
};
