<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Budget;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;

/**
 * @internal PR2 (PRE-03): la ejecución del presupuesto aprobado de un año, por cuenta: lo
 * presupuestado contra lo real del mes elegido y del acumulado (enero hasta ese mes).
 *
 * - Lo real es el de Ingresos y egresos (RE3), por caja: ingresos por lo cobrado, egresos por lo
 *   pagado sin anular.
 * - Las cuentas con movimiento y sin presupuesto entran con presupuesto 0 (`budgeted` en false).
 *   A cuenta y reintegros no tienen cuenta: van como filas de ingresos sin presupuesto.
 * - Diferencia = real − presupuestado. En egresos, positiva es gastar de más.
 * - Porcentaje: real sobre presupuestado, entero; sin presupuesto, null.
 *
 * @phpstan-type Summary array{account: string, budgeted: bool, month_budget: int, month_actual: int, ytd_budget: int, ytd_actual: int, year_budget: int, difference: int, percent: int|null}
 * @phpstan-type Line array{account_id: int|null, account: string, budgeted: bool, budget: list<int>, actual: list<int>, month_budget: int, month_actual: int, ytd_budget: int, ytd_actual: int, year_budget: int, difference: int, percent: int|null}
 */
final class BudgetExecution
{
    /**
     * El mes que se muestra si no se elige otro: el actual en el año en curso; si no, diciembre.
     */
    public static function defaultMonth(int $year): int
    {
        $current = app(DescribeActiveCondominium::class)->handle()['current_month'];

        return $year === $current->year ? $current->month : 12;
    }

    /**
     * @return array{
     *     year: int,
     *     month: int,
     *     version: int,
     *     income: list<Line>,
     *     expenses: list<Line>,
     *     income_total: Line,
     *     expense_total: Line,
     *     result: Line
     * }|null sin presupuesto aprobado
     */
    public static function for(int $year, int $month, ?Budget $budget = null): ?array
    {
        $budget ??= Budgets::approved($year);

        if ($budget === null) {
            return null;
        }

        $month = max(1, min(12, $month));
        $amounts = $budget->amounts();
        $real = IncomeAndExpenses::year($year);
        $labels = Account::query()->whereIn('id', array_keys($amounts))->get(['id', 'code', 'name', 'type'])->keyBy('id');

        $section = function (array $actualLines, bool $income) use ($amounts, $labels, $month): array {
            $lines = [];

            foreach ($actualLines as $line) {
                $lines[$line['account_id']] = ['account_id' => $line['account_id'], 'account' => $line['account'], 'actual' => $line['values']];
            }

            foreach ($labels as $account) {
                if (($account->type === AccountType::Income) === $income && ! isset($lines[$account->id])) {
                    $lines[$account->id] = ['account_id' => $account->id, 'account' => $account->code.' · '.$account->name, 'actual' => array_fill(0, 12, 0)];
                }
            }

            $lines = array_map(fn (array $line): array => self::line(
                $line['account_id'], $line['account'], $amounts[$line['account_id']] ?? null, $line['actual'], $month,
            ), array_values($lines));
            usort($lines, fn (array $a, array $b): int => strcmp($a['account'], $b['account']));

            return $lines;
        };

        $income = [
            ...$section($real['income'], true),
            ...array_filter([
                self::line(null, __('A cuenta (saldo a favor)'), null, $real['credit']['values'], $month),
                self::line(null, __('Reintegros'), null, $real['refunds']['values'], $month),
            ], fn (array $line): bool => array_filter($line['actual']) !== []),
        ];
        $expenses = $section($real['expenses'], false);
        $incomeTotal = self::total(__('Total ingresos'), $income, $month);
        $expenseTotal = self::total(__('Total egresos'), $expenses, $month);

        return [
            'year' => $year,
            'month' => $month,
            'version' => $budget->version,
            'income' => $income,
            'expenses' => $expenses,
            'income_total' => $incomeTotal,
            'expense_total' => $expenseTotal,
            'result' => self::line(null, __('Resultado'), array_map(fn (int $a, int $b): int => $a - $b, $incomeTotal['budget'], $expenseTotal['budget']),
                array_map(fn (int $a, int $b): int => $a - $b, $incomeTotal['actual'], $expenseTotal['actual']), $month, budgeted: true),
        ];
    }

    /**
     * Sin los doce meses: lo que muestran la pantalla, la rendición y el panel.
     *
     * @param  array{year: int, month: int, version: int, income: list<Line>, expenses: list<Line>, income_total: Line, expense_total: Line, result: Line}  $execution
     * @return array{year: int, month: int, version: int, income: list<Summary>, expenses: list<Summary>, income_total: Summary, expense_total: Summary, result: Summary}
     */
    public static function summary(array $execution): array
    {
        $line = fn (array $line): array => [
            'account' => $line['account'],
            'budgeted' => $line['budgeted'],
            'month_budget' => $line['month_budget'],
            'month_actual' => $line['month_actual'],
            'ytd_budget' => $line['ytd_budget'],
            'ytd_actual' => $line['ytd_actual'],
            'year_budget' => $line['year_budget'],
            'difference' => $line['difference'],
            'percent' => $line['percent'],
        ];

        return [
            'year' => $execution['year'],
            'month' => $execution['month'],
            'version' => $execution['version'],
            'income' => array_map($line, $execution['income']),
            'expenses' => array_map($line, $execution['expenses']),
            'income_total' => $line($execution['income_total']),
            'expense_total' => $line($execution['expense_total']),
            'result' => $line($execution['result']),
        ];
    }

    /**
     * Las cuentas de egreso con presupuesto que en el acumulado gastaron más de lo previsto.
     *
     * @param  array{expenses: list<Line>}  $execution
     * @return list<Line>
     */
    public static function overspent(array $execution): array
    {
        return array_values(array_filter($execution['expenses'], fn (array $line): bool => $line['budgeted'] && $line['ytd_actual'] > $line['ytd_budget']));
    }

    /**
     * @param  list<int>|null  $budget
     * @param  list<int>  $actual
     * @return Line
     */
    private static function line(?int $accountId, string $label, ?array $budget, array $actual, int $month, ?bool $budgeted = null): array
    {
        $budgetValues = $budget ?? array_fill(0, 12, 0);
        $ytdBudget = array_sum(array_slice($budgetValues, 0, $month));
        $ytdActual = array_sum(array_slice($actual, 0, $month));

        return [
            'account_id' => $accountId,
            'account' => $label,
            'budgeted' => $budgeted ?? $budget !== null,
            'budget' => $budgetValues,
            'actual' => $actual,
            'month_budget' => $budgetValues[$month - 1],
            'month_actual' => $actual[$month - 1],
            'ytd_budget' => $ytdBudget,
            'ytd_actual' => $ytdActual,
            'year_budget' => array_sum($budgetValues),
            'difference' => $ytdActual - $ytdBudget,
            'percent' => $ytdBudget > 0 ? (int) round($ytdActual * 100 / $ytdBudget) : null,
        ];
    }

    /**
     * @param  list<Line>  $lines
     * @return Line
     */
    private static function total(string $label, array $lines, int $month): array
    {
        $budget = array_fill(0, 12, 0);
        $actual = array_fill(0, 12, 0);

        foreach ($lines as $line) {
            foreach (range(0, 11) as $i) {
                $budget[$i] += $line['budget'][$i];
                $actual[$i] += $line['actual'][$i];
            }
        }

        return self::line(null, $label, $budget, $actual, $month, budgeted: true);
    }
}
