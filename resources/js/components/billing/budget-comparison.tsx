import type { ReactNode } from 'react';
import type { BudgetExecution, BudgetLine } from '@/lib/budgets';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';

/**
 * PR2: presupuestado contra real por cuenta, del mes y del acumulado. En la rendición, solo eso;
 * en la ejecución (`full`), también la diferencia, el porcentaje y el presupuesto del año.
 * Diferencia = real − presupuestado: en rojo, el ingreso por debajo o el egreso por encima.
 */
export function BudgetComparison({
    execution,
    currency,
    full = false,
}: {
    execution: BudgetExecution;
    currency: string | undefined;
    full?: boolean;
}) {
    const money = (amount: number) => formatMoney(amount, currency);
    const columns = full ? 8 : 5;

    const row = (
        line: BudgetLine,
        kind: 'income' | 'expense' | 'result',
        strong = false,
    ) => {
        const bad =
            line.budgeted &&
            (kind === 'expense' ? line.difference > 0 : line.difference < 0);

        return (
            <tr
                key={line.account}
                className={cn('border-t', strong && 'font-medium')}
                data-budget-line={line.account}
            >
                <td className="sticky left-0 min-w-48 bg-background px-3 py-2">
                    {line.account}
                    {!line.budgeted && (
                        <span className="ml-2 text-xs text-muted-foreground">
                            sin presupuesto
                        </span>
                    )}
                </td>
                {[
                    line.month_budget,
                    line.month_actual,
                    line.ytd_budget,
                    line.ytd_actual,
                ].map((amount, i) => (
                    <td
                        key={i}
                        className="px-3 py-2 text-right whitespace-nowrap"
                    >
                        {money(amount)}
                    </td>
                ))}
                {full && (
                    <>
                        <td
                            className={cn(
                                'px-3 py-2 text-right whitespace-nowrap',
                                bad && 'text-destructive',
                            )}
                            data-difference
                        >
                            {money(line.difference)}
                        </td>
                        <td
                            className={cn(
                                'px-3 py-2 text-right whitespace-nowrap',
                                bad && 'text-destructive',
                            )}
                        >
                            {line.percent === null ? '—' : `${line.percent} %`}
                        </td>
                        <td className="px-3 py-2 text-right whitespace-nowrap">
                            {money(line.year_budget)}
                        </td>
                    </>
                )}
            </tr>
        );
    };

    const heading = (label: ReactNode) => (
        <tr className="bg-muted/50">
            <th
                colSpan={columns}
                className="sticky left-0 px-3 py-2 text-left font-medium"
            >
                {label}
            </th>
        </tr>
    );

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="text-muted-foreground">
                    <tr>
                        <th className="sticky left-0 bg-background px-3 py-2 text-left font-medium">
                            Cuenta
                        </th>
                        {[
                            'Presupuesto del mes',
                            'Real del mes',
                            'Presupuesto acumulado',
                            'Real acumulado',
                            ...(full
                                ? [
                                      'Diferencia',
                                      '% ejecutado',
                                      'Presupuesto del año',
                                  ]
                                : []),
                        ].map((label) => (
                            <th
                                key={label}
                                className="px-3 py-2 text-right font-medium"
                            >
                                {label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody data-section="income">
                    {heading('Ingresos')}
                    {execution.income.map((line) => row(line, 'income'))}
                    {row(execution.income_total, 'income', true)}
                </tbody>
                <tbody data-section="expense">
                    {heading('Egresos')}
                    {execution.expenses.map((line) => row(line, 'expense'))}
                    {row(execution.expense_total, 'expense', true)}
                </tbody>
                <tbody>{row(execution.result, 'result', true)}</tbody>
            </table>
        </div>
    );
}
