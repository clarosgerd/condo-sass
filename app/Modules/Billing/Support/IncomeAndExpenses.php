<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Models\Refund;
use Illuminate\Support\Collection;

/**
 * @internal RE3 (REP-08): ingresos y egresos de un año, mes a mes y por cuenta, por lo que entró y
 * salió de caja (no por lo emitido), para compararlos con los egresos, que son pagos.
 *
 * - Ingresos de una cuenta en un mes: lo que los abonos de ese mes pagaron de sus cargos (aunque el
 *   cargo sea de otro mes).
 * - A cuenta: lo de los abonos del mes que todavía no pagó ningún cargo (saldo a favor). Cuando se
 *   aplica a un cargo, pasa a la cuenta de ese cargo, en el mes del abono.
 * - Reintegros: lo devuelto en el mes, en negativo.
 * - Custodia (garantías): lo cobrado en cuentas de custodia va aparte; no es ingreso del condominio.
 * - Egresos: los registrados (sin los anulados), por la fecha del gasto.
 *
 * Así, ingresos + custodia = abonos − reintegros del mes, el mismo "Cobrado este mes" del panel.
 */
final class IncomeAndExpenses
{
    /**
     * @return array{
     *     months: list<string>,
     *     income: list<array{account_id: int, account: string, values: list<int>, total: int, previous: int}>,
     *     credit: array{values: list<int>, total: int, previous: int},
     *     refunds: array{values: list<int>, total: int, previous: int},
     *     income_total: array{values: list<int>, total: int, previous: int},
     *     custody: list<array{account_id: int, account: string, values: list<int>, total: int, previous: int}>,
     *     expenses: list<array{account_id: int, account: string, values: list<int>, total: int, previous: int}>,
     *     expense_total: array{values: list<int>, total: int, previous: int},
     *     result: array{values: list<int>, total: int, previous: int}
     * }
     */
    public static function year(int $year): array
    {
        $months = array_map(fn (int $month) => sprintf('%04d-%02d', $year, $month), range(1, 12));
        $range = [sprintf('%04d-01-01', $year - 1), sprintf('%04d-12-31', $year)];
        $accounts = Account::query()->orderBy('code')->get(['id', 'code', 'name', 'type'])->keyBy('id');

        $allocated = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->join('charges', 'charges.id', '=', 'payment_allocations.charge_id')
            ->whereBetween('payments.paid_on', $range)
            ->groupBy('charges.account_id', 'month')
            ->selectRaw("charges.account_id as account_id, to_char(payments.paid_on, 'YYYY-MM') as month, sum(payment_allocations.amount)::bigint as amount")
            ->toBase()->get();
        $paid = self::byMonth(Payment::query()->whereBetween('paid_on', $range)->groupBy('month')
            ->selectRaw("to_char(paid_on, 'YYYY-MM') as month, sum(amount)::bigint as amount")->toBase()->get());
        $refunded = self::byMonth(Refund::query()->whereBetween('refunded_on', $range)->groupBy('month')
            ->selectRaw("to_char(refunded_on, 'YYYY-MM') as month, sum(amount)::bigint as amount")->toBase()->get());
        $spent = Expense::query()->whereNull('voided_at')->whereBetween('spent_on', $range)
            ->groupBy('account_id', 'month')
            ->selectRaw("account_id, to_char(spent_on, 'YYYY-MM') as month, sum(amount)::bigint as amount")
            ->toBase()->get();

        $allocatedByMonth = self::byMonth($allocated);
        $credit = [];
        foreach (array_unique([...array_keys($paid), ...array_keys($allocatedByMonth)]) as $month) {
            $credit[$month] = ($paid[$month] ?? 0) - ($allocatedByMonth[$month] ?? 0);
        }

        $perAccount = function (Collection $rows) use ($accounts, $months, $year): array {
            $lines = [];

            foreach ($rows->groupBy('account_id') as $accountId => $accountRows) {
                $account = $accounts->get((int) $accountId);

                if ($account === null) {
                    continue;
                }

                $lines[] = [
                    'account_id' => $account->id,
                    'account' => $account->code.' · '.$account->name,
                    'type' => $account->type,
                    ...self::line(self::byMonth($accountRows), $months, $year),
                ];
            }

            usort($lines, fn (array $a, array $b) => strcmp($a['account'], $b['account']));

            return $lines;
        };

        $incomeLines = $perAccount($allocated);
        $income = array_values(array_map(self::withoutType(...), array_filter($incomeLines, fn (array $line) => $line['type'] !== AccountType::Custody)));
        $custody = array_values(array_map(self::withoutType(...), array_filter($incomeLines, fn (array $line) => $line['type'] === AccountType::Custody)));
        $expenses = array_map(self::withoutType(...), $perAccount($spent));

        $creditLine = self::line($credit, $months, $year);
        $refundLine = self::line(array_map(fn (int $amount) => -$amount, $refunded), $months, $year);
        $incomeTotal = self::sum([...$income, $creditLine, $refundLine]);
        $expenseTotal = self::sum($expenses);

        return [
            'months' => $months,
            'income' => $income,
            'credit' => $creditLine,
            'refunds' => $refundLine,
            'income_total' => $incomeTotal,
            'custody' => $custody,
            'expenses' => $expenses,
            'expense_total' => $expenseTotal,
            'result' => self::difference($incomeTotal, $expenseTotal),
        ];
    }

    /**
     * @param  iterable<mixed>  $rows  con `month` y `amount`
     * @return array<string, int>
     */
    private static function byMonth(iterable $rows): array
    {
        $amounts = [];

        foreach ($rows as $row) {
            $month = (string) data_get($row, 'month');
            $amounts[$month] = ($amounts[$month] ?? 0) + (int) data_get($row, 'amount');
        }

        return $amounts;
    }

    /**
     * Los doce meses del año, su total y el total del año anterior.
     *
     * @param  array<string, int>  $amounts  mes (AAAA-MM) → centavos
     * @param  list<string>  $months
     * @return array{values: list<int>, total: int, previous: int}
     */
    private static function line(array $amounts, array $months, int $year): array
    {
        $values = array_map(fn (string $month) => $amounts[$month] ?? 0, $months);
        $previous = 0;

        foreach ($amounts as $month => $amount) {
            if (str_starts_with($month, ($year - 1).'-')) {
                $previous += $amount;
            }
        }

        return ['values' => $values, 'total' => array_sum($values), 'previous' => $previous];
    }

    /**
     * @param  list<array{values: list<int>, total: int, previous: int}>  $lines
     * @return array{values: list<int>, total: int, previous: int}
     */
    private static function sum(array $lines): array
    {
        $values = array_fill(0, 12, 0);
        $previous = 0;

        foreach ($lines as $line) {
            foreach ($line['values'] as $i => $value) {
                $values[$i] += $value;
            }

            $previous += $line['previous'];
        }

        return ['values' => array_values($values), 'total' => array_sum($values), 'previous' => $previous];
    }

    /**
     * @param  array{values: list<int>, total: int, previous: int}  $a
     * @param  array{values: list<int>, total: int, previous: int}  $b
     * @return array{values: list<int>, total: int, previous: int}
     */
    private static function difference(array $a, array $b): array
    {
        $values = array_map(fn (int $x, int $y) => $x - $y, $a['values'], $b['values']);

        return ['values' => $values, 'total' => $a['total'] - $b['total'], 'previous' => $a['previous'] - $b['previous']];
    }

    /**
     * @param  array{account_id: int, account: string, type: AccountType, values: list<int>, total: int, previous: int}  $line
     * @return array{account_id: int, account: string, values: list<int>, total: int, previous: int}
     */
    private static function withoutType(array $line): array
    {
        unset($line['type']);

        return $line;
    }
}
