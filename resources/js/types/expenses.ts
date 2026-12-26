import type { ImportRowError } from './tenancy';
import type { BudgetExecution } from '@/lib/budgets';

/** EG1: un egreso en el listado. */
export type ExpenseRow = {
    id: number;
    number: string;
    spent_on: string;
    account: string;
    supplier: string | null;
    supplier_id: number | null;
    description: string;
    amount: number;
    method: string;
    method_label: string;
    reference: string | null;
    has_receipt: boolean;
    void: boolean;
};

/** EG1 (ACC-21): un proveedor del condominio. */
export type Supplier = {
    id: number;
    name: string;
    nit: string | null;
    contact_name: string | null;
    phone: string | null;
    email: string | null;
    notes: string | null;
    is_active: boolean;
    /** SD1 (ACC-21): rubro, si se recomienda a los residentes y la nota que ven ellos. */
    category: string | null;
    category_label: string | null;
    recommended: boolean;
    public_note: string | null;
};

/** SD1 (ACC-21): un proveedor recomendado, como lo ve un residente. */
export type RecommendedSupplier = {
    id: number;
    name: string;
    category: string;
    category_label: string;
    contact_name: string | null;
    phone: string;
    public_note: string | null;
};

/** EG2 (EGR-04): un gasto fijo en el listado. */
export type ExpenseTemplateRow = {
    id: number;
    description: string;
    account: string;
    supplier: string | null;
    /** RE5 (PER-10): de quién es el sueldo. */
    staff_member: string | null;
    amount: number;
    method_label: string;
    day: number;
    is_active: boolean;
    expenses_count: number;
};

/** EG2: un gasto fijo propuesto en la carga del mes. `expense`: el ya cargado ese mes. */
export type FixedExpenseProposal = {
    template_id: number;
    description: string;
    account: string;
    supplier: string | null;
    method: string;
    method_label: string;
    amount: number;
    spent_on: string;
    expense: { id: number; number: string; amount: number } | null;
};

/** EG2 (EGR-05): resultado de la carga de egresos. */
export type ExpenseImportResult = {
    created: number;
    amount: number;
    rows_imported: number;
    rows_failed: number;
    /** Id del reporte de errores para bajar en Excel; null si no hubo errores. */
    report: string | null;
    errors: ImportRowError[];
};

/** RE4: los números de una rendición de cuentas (en vivo o fijos al cerrar). Montos en centavos. */
export type MonthlyReportData = {
    period: string;
    generated_at: string;
    opening_balance: number;
    income: { account: string; amount: number }[];
    credit: number;
    refunds: number;
    late: { payments: number; refunds: number; amount: number };
    income_total: number;
    expenses: {
        account: string;
        amount: number;
        items: {
            number: string;
            date: string;
            supplier: string | null;
            description: string;
            amount: number;
        }[];
    }[];
    expense_total: number;
    result: number;
    closing_balance: number;
    custody: { account: string; amount: number }[];
    collection: { issued: number; collected: number; rate: number | null };
    debt: { overdue: number; in_arrears: number; units: number; as_of: string };
    notes: string | null;
    /** PR2: con presupuesto aprobado del año; las rendiciones anteriores no lo tienen. */
    budget?: BudgetExecution | null;
    /** FO1: por fondo y el saldo libre; las rendiciones anteriores no lo tienen. */
    funds?: {
        lines: {
            name: string;
            target: number | null;
            opening: number;
            income: number;
            expenses: number;
            transfers: number;
            closing: number;
        }[];
        total: number;
        free: number;
    } | null;
    /** CJ1: por caja, con el saldo inicial de todas cargado; las anteriores no lo tienen. */
    treasuries?: {
        lines: {
            name: string;
            opening: number;
            in: number;
            out: number;
            transfers_in: number;
            transfers_out: number;
            closing: number;
        }[];
        total: { opening: number; in: number; out: number; closing: number };
        difference: number;
    } | null;
};

export type MonthlyReportStatus = 'draft' | 'closed' | 'observed' | 'approved';
