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
