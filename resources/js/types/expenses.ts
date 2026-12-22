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
};
