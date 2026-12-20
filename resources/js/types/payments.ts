/** W1: un cobro por QR de quien entra. Montos en centavos. */
export type PaymentIntent = {
    id: number;
    title: string;
    reference: string;
    status:
        | 'created'
        | 'pending'
        | 'paid'
        | 'expired'
        | 'cancelled'
        | 'mismatch';
    status_label: string;
    review_label: string | null;
    resolution: 'applied' | 'refund' | 'refunded' | null;
    resolution_note: string | null;
    refunded_on: string | null;
    refund_reference: string | null;
    amount: number;
    paid_amount: number | null;
    currency: string;
    qr_image: string | null;
    expires_at: string;
    paid_at: string | null;
    simulated: boolean;
    /** X2: el pago de un plan a la plataforma, no a un condominio. */
    platform: boolean;
    receipt_url: string | null;
    back_url: string;
};

export type OpenIntent = Pick<
    PaymentIntent,
    'id' | 'title' | 'amount' | 'status' | 'status_label' | 'expires_at'
>;

/** W1: un cargo para pagar por QR. total suma desde el más antiguo hasta este. */
export type PayableCharge = {
    id: number;
    concept: string;
    due_date: string;
    balance: number;
    total: number;
};

/** W2: un pago por QR para la administración. Montos en centavos. */
export type QrPaymentRow = {
    id: number;
    unit: string;
    resident: string | null;
    reference: string;
    amount: number;
    paid_amount: number | null;
    created_at: string;
    paid_at: string | null;
    status: PaymentIntent['status'];
    status_label: string;
    review_label: string | null;
    needs_review: boolean;
    to_refund: boolean;
};

export type QrPaymentDetail = QrPaymentRow & {
    resident_email: string | null;
    resolved_by: string | null;
    resolved_at: string | null;
    resolution_note: string | null;
    refunded_on: string | null;
    refund_reference: string | null;
    payment_id: number | null;
    receipt_number: string | null;
};

/** W3: lo cobrado por QR en un día. */
export type QrDayRow = {
    day: string;
    generated: number;
    unpaid: number;
    payments: number;
    received: number;
    registered: number;
    review: number;
    to_refund: number;
    refunded: number;
};
