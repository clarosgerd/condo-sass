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

/** PR2: una cuenta en la ejecución del presupuesto (mes elegido y acumulado de enero a ese mes). */
export type BudgetLine = {
    account: string;
    budgeted: boolean;
    month_budget: number;
    month_actual: number;
    ytd_budget: number;
    ytd_actual: number;
    year_budget: number;
    difference: number;
    percent: number | null;
};

export type BudgetExecution = {
    year: number;
    month: number;
    version: number;
    income: BudgetLine[];
    expenses: BudgetLine[];
    income_total: BudgetLine;
    expense_total: BudgetLine;
    result: BudgetLine;
};
