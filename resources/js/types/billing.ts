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
    /** F2: día del mes en que vencen sus cargos. */
    due_day: number;
    /** PL2: su cuota mensual es la base del cobro por uso de la plataforma. */
    is_ordinary: boolean;
    /** SP5: el servicio que cobra (luz, agua, gas u otro), o nulo. */
    service_type: string | null;
    service_label: string | null;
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

/** F2: una corrida de "generar cargos". Montos en centavos. */
export type ChargeBatch = {
    id: number;
    period: string;
    account: { code: string; name: string };
    /** PL1: solo en las cuotas extraordinarias. */
    concept: string | null;
    due_date: string | null;
    charges_count: number;
    total: number;
    generated_by: string | null;
    created_at: string | null;
};

/** F2: estado de una vivienda en la vista previa de la generación. */
export type ChargePlanStatus = 'new' | 'existing' | 'no_amount' | 'exempt';

export type ChargePlanRow = {
    id: number;
    code: string;
    type_label: string;
    amount: number | null;
    override: boolean;
    status: ChargePlanStatus;
};

/** PL1: vista previa de una cuota extraordinaria. */
export type ExtraordinaryPreview = {
    rows: {
        id: number;
        code: string;
        type_label: string;
        aliquot: string | null;
        amount: number | null;
        status: ChargePlanStatus;
    }[];
    totals: ChargePreview['totals'];
};

export type ChargePreview = {
    concept: string;
    due_date: string;
    rate: { effective_from: string; method_label: string } | null;
    rows: ChargePlanRow[];
    totals: {
        new: number;
        new_total: number;
        existing: number;
        no_amount: number;
        exempt: number;
    };
};

/** F2: cargo de una vivienda. */
export type ChargeRow = {
    id: number;
    unit: string;
    unit_type: string | null;
    concept: string;
    amount: number;
    due_date: string;
    status: 'pending' | 'partial' | 'paid' | 'void';
    status_label: string;
};

/** F3: cargo en el listado de todos los cargos y en su detalle. */
export type ChargeListRow = {
    id: number;
    unit: string;
    account: string;
    concept: string;
    period: string;
    amount: number;
    due_date: string;
    status: 'pending' | 'partial' | 'paid' | 'void';
    status_label: string;
    individual: boolean;
};

export type ChargeDetail = ChargeListRow & {
    unit_type: string | null;
    account_name: string;
    batch_id: number | null;
    created_at: string | null;
    voided_at: string | null;
    voided_by: string | null;
    void_reason: string | null;
    paid_amount: number;
};

/** G1: un abono que cubrió (parte de) un cargo. */
export type ChargePayment = {
    id: number;
    payment_id: number;
    paid_on: string;
    method_label: string;
    amount: number;
};

/** F3: asiento del libro de un cargo (el débito y, si se anuló, su contra-asiento). */
export type ChargeLedgerEntry = {
    id: number;
    direction: 'debit' | 'credit';
    direction_label: string;
    amount: number;
    description: string | null;
    is_reversal: boolean;
    occurred_at: string;
};

/** F4: resultado de la carga de consumos por plantilla. Montos en centavos. */
export type ConsumptionImportResult = {
    charges: number;
    total: number;
    without_consumption: number;
    rows_failed: number;
    batch_id: number | null;
    /** Id del reporte de errores para bajar en Excel; null si no hubo errores. */
    report: string | null;
    errors: ImportRowError[];
};

/** F5: una fila del resumen de cargos por período y cuenta. */
export type ChargeSummaryRow = {
    key: string;
    period: string;
    account_id: number;
    account: string;
    units_up_to_date: number;
    units_unpaid: number;
    total: number;
    collected: number;
    balance: number;
    /** H3: lo cobrado con abonos de después del vencimiento. */
    recovered: number;
};

/** F5: totales de un período y cuenta. */
export type ChargeSummaryTotals = {
    units_up_to_date: number;
    units_unpaid: number;
    total: number;
    collected: number;
    balance: number;
    recovered: number;
};

/** H3: indicadores del período filtrado. */
export type PeriodIndicators = {
    units: number;
    units_unpaid: number;
    total: number;
    collected: number;
    balance: number;
    recovered: number;
};

/** H3: indicadores de la deuda de hoy, los mismos del estado de deudas. */
export type DebtIndicators = {
    units: number;
    in_arrears: number;
    debt: number;
    overdue: number;
};

/** H3: un tramo de antigüedad de la deuda. */
export type AgingBucket = {
    key: string;
    label: string;
    amount: number;
    units: number;
};

/** F5: lo de una vivienda en un período y cuenta. */
export type ChargeSummaryUnit = {
    unit_id: number;
    unit: string;
    unit_type: string | null;
    charges_count: number;
    total: number;
    collected: number;
    balance: number;
    up_to_date: boolean;
};

/** G1: un abono en el listado. */
export type PaymentRow = {
    id: number;
    /** G2: número de recibo, "000123". */
    receipt_number: string;
    unit: string;
    method: 'cash' | 'transfer' | 'deposit';
    method_label: string;
    amount: number;
    allocated: number;
    /** G4: lo reintegrado de este abono. */
    refunded: number;
    /** Lo que queda a favor: ni asignado ni reintegrado. */
    unallocated: number;
    paid_on: string;
    reference: string | null;
    has_receipt: boolean;
};

/** G1: detalle de un abono. */
export type PaymentDetail = PaymentRow & {
    unit_type: string | null;
    notes: string | null;
    receipt_name: string | null;
    recorded_by: string | null;
    created_at: string | null;
    /** CJ1: por qué caja entró. */
    treasury_id: number;
    treasury: string;
};

/** G1: qué parte de un abono cubrió un cargo. */
export type PaymentAllocationRow = {
    id: number;
    charge_id: number;
    account: string;
    concept: string;
    period: string;
    amount: number;
    charge_status: 'pending' | 'partial' | 'paid' | 'void';
    charge_status_label: string;
};

/** G1: cargo abierto de una vivienda, en el orden en que lo cubre un abono. */
export type OpenCharge = {
    id: number;
    account: string;
    concept: string;
    period: string;
    due_date: string;
    balance: number;
};

/** G1: asiento de un abono en el libro. */
export type PaymentLedgerEntry = {
    id: number;
    account: string;
    direction: 'debit' | 'credit';
    direction_label: string;
    amount: number;
    description: string | null;
    occurred_at: string;
};

/** G3: estado de una solicitud de pago de un residente. */
export type PaymentRequestStatus = 'pending' | 'approved' | 'rejected';

/** G3: fila de solicitud de pago. Montos en centavos. */
export type PaymentRequestRow = {
    id: number;
    created_at: string | null;
    paid_on: string;
    submitter: string | null;
    unit: string;
    method: 'transfer' | 'deposit';
    method_label: string;
    amount: number;
    reference: string | null;
    status: PaymentRequestStatus;
    status_label: string;
};

/** G3: detalle de una solicitud, para revisarla. */
export type PaymentRequestDetail = PaymentRequestRow & {
    unit_type: string | null;
    submitter_email: string | null;
    notes: string | null;
    receipt_name: string;
    reviewed_by: string | null;
    reviewed_at: string | null;
    rejection_reason: string | null;
    payment_id: number | null;
    receipt_number: string | null;
};

/** G3: una solicitud vista por quien la mandó. */
export type MyPaymentRequestRow = PaymentRequestRow & {
    receipt_name: string;
    rejection_reason: string | null;
    reviewed_at: string | null;
    receipt_number: string | null;
};

/** G3: la cuenta del condominio donde pagan los residentes. */
export type BankAccount = {
    bank_name: string;
    account_type: string | null;
    account_number: string;
    holder_name: string;
    holder_document: string | null;
    instructions: string | null;
};

/** Bloque U: el QR propio del condominio. expired solo para la administración. */
export type CollectionQr = {
    url: string;
    expires_on: string | null;
    expired?: boolean;
};

/** G4: un reintegro (devolución de saldo a favor). Montos en centavos. */
export type RefundRow = {
    id: number;
    refunded_on: string;
    method: 'cash' | 'transfer' | 'deposit';
    method_label: string;
    amount: number;
    reason: string;
    reference: string | null;
    recorded_by: string | null;
    treasury_id: number;
    treasury: string;
};

/** G4: fila de la lista de reintegros, con su abono. */
export type RefundListRow = RefundRow & {
    unit: string;
    payment_id: number;
    receipt_number: string;
};

/** H1: deuda de una vivienda hoy. Montos en centavos. */
export type DebtRow = {
    unit_id: number;
    code: string;
    contact: string | null;
    debt: number;
    overdue: number;
    months: number;
    /** "2026-10": el período vencido más antiguo. */
    oldest_period: string | null;
    in_arrears: boolean;
    /** WP1: solo si tiene algo vencido. */
    reminder: DebtReminder | null;
};

/** WP1 (BIL-16): el recordatorio de deuda por WhatsApp de una vivienda. url null: falta algo (missing). */
export type DebtReminder = {
    url: string | null;
    phone: string | null;
    missing: 'contact' | 'phone' | null;
    /** La última vez que se abrió (ISO). */
    last_at: string | null;
};

/** H2: regla de mora de una cuenta, como se edita. value: "50.00" (Bs.) o "2.50" (%). */
export type LateFeeRuleForm = {
    fee_account_id: number;
    grace_days: number;
    type: 'fixed' | 'percent';
    value: string;
    is_active: boolean;
};

/** H4: un movimiento del estado de cuenta. debit: lo cargado; credit: lo abonado. */
export type StatementMovement = {
    date: string;
    kind: 'charge' | 'void' | 'payment' | 'refund';
    description: string;
    debit: number;
    credit: number;
    balance: number;
};

/** H4: estado de cuenta de una vivienda entre dos fechas. Saldo positivo: debe. */
export type AccountStatement = {
    opening: number;
    closing: number;
    debits: number;
    credits: number;
    /** Lo asentado después del cierre (cargos de períodos que todavía no empezaron). */
    after: number;
    movements: StatementMovement[];
};

/** I1: una unidad del residente con su deuda de hoy. balance: saldo del libro (negativo: a favor). */
export type MyUnit = {
    id: number;
    code: string;
    type_label: string;
    relation_label: string;
    debt: number;
    overdue: number;
    months: number;
    in_arrears: boolean;
    balance: number;
};

/** I1: un abono registrado a una unidad del residente. */
export type MyPaymentRow = {
    id: number;
    receipt_number: string;
    unit: string;
    paid_on: string;
    method_label: string;
    amount: number;
};
