/** SP5: una cuenta de servicio (luz, agua, gas u otro) para elegir. */
export type ServiceAccountOption = {
    value: number;
    label: string;
    service_label: string | null;
    /** kWh o m³; nulo para otro servicio. */
    unit: string | null;
};

/** SP5: una vivienda en la carga de lecturas del mes. */
export type UtilityReadingRow = {
    unit_id: number;
    code: string;
    supply_number: string | null;
    provider: string | null;
    previous: string | null;
    current: string | null;
    /** Monto del cargo del mes, en centavos, si ya se cargó. */
    amount: number | null;
    charged: boolean;
};

/** SP5: el medidor de una vivienda. */
export type UtilityMeterRow = {
    unit_id: number;
    code: string;
    utility_provider_id: number | null;
    supply_number: string | null;
};

export type UtilityProviderOption = {
    value: number;
    label: string;
    supply_label: string;
    /** SC1: `here` = de la ciudad del condominio o nacional; null si el condominio no tiene ciudad. */
    group: 'here' | 'other' | null;
};

/** SP5: resultado de guardar las lecturas del mes. */
export type UtilityReadingsResult = {
    charges: number;
    total: number;
    without_consumption: number;
    rows_failed: number;
    batch_id: number | null;
    errors: { code: string | null; messages: string[] }[];
};

/** SP6: una factura de servicio subida, en la lista. */
export type UtilityBillSummary = {
    id: number;
    name: string;
    status: 'pending' | 'extracted' | 'failed' | 'verified' | 'discarded';
    status_label: string;
    method: string | null;
    error: string | null;
    provider: string | null;
    unit: string | null;
    account: string | null;
    period: string | null;
    amount: number | null;
    created_at: string | null;
};

/** SP6: la factura para verificar, con lo que se leyó. */
export type UtilityBillDetail = UtilityBillSummary & {
    mime: string;
    file_url: string;
    supply_number: string | null;
    account_id: number | null;
    unit_id: number | null;
    previous: string | null;
    current: string | null;
    amount_input: string | null;
    due_date: string | null;
    charge_id: number | null;
};

/** SC2: una empresa del catálogo de la plataforma. */
export type UtilityProviderRow = {
    id: number;
    name: string;
    legal_name: string;
    nit: string | null;
    city: string;
    city_label: string;
    service_type: string;
    service_label: string;
    unit: string;
    supply_label: string;
    keywords: string[];
    is_active: boolean;
};

/** SC2: las ciudades (9 departamentos y Nacional) y los servicios del catálogo. */
export type UtilityProviderOptions = {
    cities: { value: string; label: string }[];
    services: { value: string; label: string }[];
};
