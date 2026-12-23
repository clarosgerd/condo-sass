<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Models\Treasury;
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
 * - CJ1 (CAJ-04): con el saldo inicial de todas las cajas cargado, el detalle por caja. Es el saldo
 *   real, con las garantías en custodia; la diferencia con el saldo final se muestra.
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
     *     budget: array<string, mixed>|null,
     *     treasuries: array{lines: list<array{name: string, opening: int, in: int, out: int, transfers_in: int, transfers_out: int, closing: int}>, total: array{opening: int, in: int, out: int, closing: int}, difference: int}|null,
     *     funds: array{lines: list<array{name: string, target: int|null, opening: int, income: int, expenses: int, transfers: int, closing: int}>, total: int, free: int}|null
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
            'treasuries' => self::treasuries($month, $opening + $incomeTotal - $expenseTotal),
            'funds' => self::funds($month, $opening + $incomeTotal - $expenseTotal),
            'budget' => ($execution = BudgetExecution::for($month->year, $month->month)) === null ? null : BudgetExecution::summary($execution),
        ];
    }

    /**
     * FO1: el mes por fondo (los que ya arrancaron) y el saldo libre: el saldo final menos lo que
     * está en los fondos. Sin fondos, null.
     *
     * @return array{lines: list<array{name: string, target: int|null, opening: int, income: int, expenses: int, transfers: int, closing: int}>, total: int, free: int}|null
     */
    private static function funds(CarbonImmutable $month, int $closingBalance): ?array
    {
        $lines = array_map(fn (array $line): array => [
            'name' => $line['name'], 'target' => $line['target'], 'opening' => $line['opening'], 'income' => $line['income'],
            'expenses' => $line['expenses'], 'transfers' => $line['transfers_in'] - $line['transfers_out'], 'closing' => $line['closing'],
        ], FundBalances::period($month->startOfMonth(), $month->endOfMonth()->startOfDay()));

        if ($lines === []) {
            return null;
        }

        $total = array_sum(array_column($lines, 'closing'));

        return ['lines' => $lines, 'total' => $total, 'free' => $closingBalance - $total];
    }

    /**
     * El mes por caja, si todas las cajas activas tienen saldo inicial y alguna vale en el mes.
     *
     * @return array{lines: list<array{name: string, opening: int, in: int, out: int, transfers_in: int, transfers_out: int, closing: int}>, total: array{opening: int, in: int, out: int, closing: int}, difference: int}|null
     */
    private static function treasuries(CarbonImmutable $month, int $closingBalance): ?array
    {
        if (Treasuries::all(activeOnly: true)->contains(fn (Treasury $treasury): bool => $treasury->opening_on === null)) {
            return null;
        }

        $lines = array_map(fn (array $line): array => [
            'name' => $line['name'], 'opening' => $line['opening'], 'in' => $line['in'], 'out' => $line['out'],
            'transfers_in' => $line['transfers_in'], 'transfers_out' => $line['transfers_out'], 'closing' => $line['closing'],
        ], TreasuryBalances::period($month->startOfMonth(), $month->endOfMonth()->startOfDay()));

        if ($lines === []) {
            return null;
        }

        $total = [
            'opening' => array_sum(array_column($lines, 'opening')),
            'in' => array_sum(array_column($lines, 'in')),
            'out' => array_sum(array_column($lines, 'out')),
            'closing' => array_sum(array_column($lines, 'closing')),
        ];

        return ['lines' => $lines, 'total' => $total, 'difference' => $total['closing'] - $closingBalance];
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
            // CJ1: los residentes ven solo la cuenta de cobro, no las demás cajas.
            'treasuries' => null,
        ];
    }
}
