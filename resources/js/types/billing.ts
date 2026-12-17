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
