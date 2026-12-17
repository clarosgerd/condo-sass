import type { ImportRowError } from './tenancy';

/** E1: cuenta de cobranza (EXPEN, EXTRA, AGUA…). */
export type Account = {
    id: number;
    code: string;
    name: string;
    type: 'income' | 'expense';
    type_label: string;
    is_system: boolean;
    is_active: boolean;
};

/** E2: resultado de la carga de cuentas por plantilla. */
export type AccountImportResult = {
    created: number;
    updated: number;
    rows_imported: number;
    rows_failed: number;
    /** Id del reporte de errores para bajar en Excel; null si no hubo errores. */
    report: string | null;
    errors: ImportRowError[];
};

/** E3: versión de la tarifa de una cuenta. Montos en centavos; *_input, para los campos. */
export type AccountRate = {
    id: number;
    effective_from: string;
    method: 'fixed' | 'aliquot' | 'by_type';
    method_label: string;
    amount: number | null;
    amount_input: string | null;
    amounts_by_type: Record<string, number> | null;
    amounts_by_type_input: Record<string, string>;
};

/** E3: lo que le toca a una vivienda con la tarifa. */
export type RateUnitRow = {
    id: number;
    code: string;
    block: string | null;
    type: string;
    type_label: string;
    aliquot: string | null;
    calculated: number | null;
    override: number | null;
    amount: number | null;
};
