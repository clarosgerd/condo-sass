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
    amount: number;
    paid_amount: number | null;
    currency: string;
    qr_image: string | null;
    expires_at: string;
    paid_at: string | null;
    simulated: boolean;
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
