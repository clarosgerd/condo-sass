/** PR1: el color del estado de un presupuesto. */
export type BudgetStatus =
    | 'draft'
    | 'submitted'
    | 'observed'
    | 'approved'
    | 'superseded';

export const BUDGET_VARIANT: Record<
    BudgetStatus,
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    draft: 'outline',
    submitted: 'secondary',
    observed: 'destructive',
    approved: 'default',
    superseded: 'outline',
};

/** 100000 en 12 → once de 8333 y diciembre con 8337: la suma da exacto. */
export function spread(total: number): number[] {
    const base = Math.floor(total / 12);

    return Array.from({ length: 12 }, (_, month) =>
        month === 11 ? total - base * 11 : base,
    );
}
