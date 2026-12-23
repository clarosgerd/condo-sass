<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;

/**
 * @internal RE4 (REP-06): los números de la rendición de un mes, por caja como Ingresos y egresos
 * (RE3).
 *
 * - Saldo inicial: el final de la rendición anterior (aprobada); en la primera, el que carga la
 *   administración.
 * - Ingresos del mes por cuenta, a cuenta y reintegros, como RE3.
 * - Registrados tarde: abonos y reintegros con fecha de un mes ya cerrado que se cargaron después
 *   del cierre de la rendición anterior. Entran acá para que el saldo siga cuadrando.
 * - Egresos por cuenta, con el detalle de cada uno. En un mes cerrado no se registran ni se anulan
 *   egresos (MonthlyReports::assertOpen), así que no hay egresos atrasados.
 * - Custodia (garantías) aparte; no suma al saldo.
 * - Cobranza de los cargos del mes y deuda vencida al momento de armarla.
 * - PR2 (PRE-04): con presupuesto aprobado del año, la comparación del mes y del acumulado
 *   (`BudgetExecution`). Lo real es el de Ingresos y egresos: lo registrado tarde cuenta en su mes.
 */
final class MonthlyReportBuilder
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListBillableUnits $units,
    ) {}

    /**
     * @return array{
     *     period: string,
     *     generated_at: string,
     *     opening_balance: int,
     *     income: list<array{account: string, amount: int}>,
     *     credit: int,
     *     refunds: int,
     *     late: array{payments: int, refunds: int, amount: int},
     *     income_total: int,
     *     expenses: list<array{account: string, amount: int, items: list<array{number: string, date: string, supplier: string|null, description: string, amount: int}>}>,
     *     expense_total: int,
     *     result: int,
     *     closing_balance: int,
     *     custody: list<array{account: string, amount: int}>,
     *     collection: array{issued: int, collected: int, rate: int|null},
     *     debt: array{overdue: int, in_arrears: int, units: int, as_of: string},
     *     notes: string|null,
     *     budget: array<string, mixed>|null
     * }
     */
    public function build(MonthlyReport $report): array
    {
        $month = $report->period;
        $index = $month->month - 1;
        $year = IncomeAndExpenses::year($month->year);
        $previous = MonthlyReports::previous($month);
        $place = $this->condominium->handle();
        $today = CarbonImmutable::now($place['timezone'])->startOfDay();

        $pick = fn (array $lines) => array_values(array_filter(array_map(
            fn (array $line) => ['account' => $line['account'], 'amount' => $line['values'][$index]],
            $lines,
        ), fn (array $line) => $line['amount'] !== 0));

        $late = $this->late($month, $previous);
        $income = $pick($year['income']);
        $credit = $year['credit']['values'][$index];
        $refunds = $year['refunds']['values'][$index];
        $incomeTotal = array_sum(array_column($income, 'amount')) + $credit + $refunds + $late['amount'];
        $expenses = $this->expenses($month);
        $expenseTotal = array_sum(array_column($expenses, 'amount'));
        $opening = $previous !== null ? (int) data_get($previous->snapshot, 'closing_balance', 0) : (int) $report->opening_balance;

        $accounts = MonthlyCollection::byAccount($month);
        $billable = array_values(array_filter($accounts, fn (array $row) => ! $row['custody']));
        $issued = array_sum(array_column($billable, 'issued'));
        $collected = array_sum(array_column($billable, 'collected'));
        $unitIds = array_column($this->units->handle(), 'id');
        $debt = DebtStatus::totals(DebtStatus::perUnit($today), $unitIds, BillingSettings::current()->delinquency_tolerance_months);

        return [
            'period' => $month->format('Y-m'),
            'generated_at' => now()->toIso8601String(),
            'opening_balance' => $opening,
            'income' => $income,
            'credit' => $credit,
            'refunds' => $refunds,
            'late' => $late,
            'income_total' => $incomeTotal,
            'expenses' => $expenses,
            'expense_total' => $expenseTotal,
            'result' => $incomeTotal - $expenseTotal,
            'closing_balance' => $opening + $incomeTotal - $expenseTotal,
            'custody' => $pick($year['custody']),
            'collection' => ['issued' => $issued, 'collected' => $collected, 'rate' => MonthlyCollection::rate($collected, $issued)],
            'debt' => ['overdue' => $debt['overdue'], 'in_arrears' => $debt['in_arrears'], 'units' => $debt['units'], 'as_of' => $today->toDateString()],
            'notes' => $report->notes,
            'budget' => ($execution = BudgetExecution::for($month->year, $month->month)) === null ? null : BudgetExecution::summary($execution),
        ];
    }

    /**
     * Lo registrado después del cierre anterior con fecha de un mes ya cerrado.
     *
     * @return array{payments: int, refunds: int, amount: int}
     */
    private function late(CarbonImmutable $month, ?MonthlyReport $previous): array
    {
        if ($previous === null || $previous->closed_at === null) {
            return ['payments' => 0, 'refunds' => 0, 'amount' => 0];
        }

        $start = $month->startOfMonth()->toDateString();
        $payments = (int) Payment::query()->where('paid_on', '<', $start)->where('created_at', '>', $previous->closed_at)->sum('amount');
        $refunds = (int) Refund::query()->where('refunded_on', '<', $start)->where('created_at', '>', $previous->closed_at)->sum('amount');

        return ['payments' => $payments, 'refunds' => -$refunds, 'amount' => $payments - $refunds];
    }

    /**
     * @return list<array{account: string, amount: int, items: list<array{number: string, date: string, supplier: string|null, description: string, amount: int}>}>
     */
    private function expenses(CarbonImmutable $month): array
    {
        $expenses = Expense::query()->whereNull('voided_at')
            ->whereBetween('spent_on', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->with(['account:id,code,name', 'supplier:id,name'])
            ->orderBy('spent_on')->orderBy('number')
            ->get();

        $groups = [];

        foreach ($expenses as $expense) {
            $account = $expense->account->code.' · '.$expense->account->name;
            $groups[$account] ??= ['account' => $account, 'amount' => 0, 'items' => []];
            $groups[$account]['amount'] += $expense->amount;
            $groups[$account]['items'][] = [
                'number' => $expense->label(),
                'date' => $expense->spent_on->toDateString(),
                'supplier' => $expense->supplier?->name,
                'description' => $expense->description,
                'amount' => $expense->amount,
            ];
        }

        ksort($groups);

        return array_values($groups);
    }

    /**
     * La versión para residentes: solo totales por cuenta, sin viviendas, nombres, detalle de egresos
     * ni notas (pueden nombrar a personas).
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function forResidents(array $snapshot): array
    {
        $expenses = data_get($snapshot, 'expenses', []);

        return [
            ...$snapshot,
            'expenses' => array_map(fn (array $line) => ['account' => $line['account'], 'amount' => $line['amount'], 'items' => []], is_array($expenses) ? $expenses : []),
            'debt' => ['overdue' => data_get($snapshot, 'debt.overdue'), 'as_of' => data_get($snapshot, 'debt.as_of')],
            // Las notas son para el directorio: pueden nombrar a personas.
            'notes' => null,
        ];
    }
}
