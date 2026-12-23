/** RE1 (REP-01): un número del panel, con el listado que lo explica. */
export type Indicator = {
    key: string;
    group: 'money' | 'today' | 'pending';
    label: string;
    value: number | null;
    format: 'money' | 'count' | 'percent';
    hint: string | null;
    href: string | null;
    tone: 'neutral' | 'good' | 'warning' | 'danger';
};

export type IndicatorGroup = {
    key: Indicator['group'];
    label: string;
    items: Indicator[];
};

/** RE1 (REP-02): una fila por condominio en el resumen; null si no ve ese dato. */
export type CondominiumSummary = {
    id: number;
    name: string;
    organization: string;
    currency: string;
    active: boolean;
    collection_rate: number | null;
    overdue_amount: number | null;
    overdue_hint: string | null;
    pending: number | null;
};
