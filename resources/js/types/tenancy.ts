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
    prev_page_url: string | null;
    next_page_url: string | null;
};
