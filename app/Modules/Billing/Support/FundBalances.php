<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\FundTransfer;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * @internal FO1 (FON-05): saldos y movimientos de cada fondo, por caja (por la fecha del cobro y
 * del gasto), como la rendición.
 *
 * - Entra: lo que los abonos pagaron de los cargos de sus cuentas mientras lo alimentaban, y lo que
 *   se apartó del saldo libre.
 * - Sale: los egresos pagados con el fondo (sin anular) y lo que volvió al saldo libre.
 * - Cuenta desde que arranca el fondo: lo anterior va en su saldo inicial.
 * - Saldo libre = saldo del condominio (el de la rendición, sin la custodia) − saldo de los fondos.
 *
 * @phpstan-type Flows array{income: int, expenses: int, transfers_in: int, transfers_out: int}
 * @phpstan-type Balance array{id: int, name: string, target: int|null, is_active: bool, starts_on: string, opening: int, income: int, expenses: int, transfers_in: int, transfers_out: int, closing: int}
 * @phpstan-type Row array{date: string, kind: string, id: int, label: string, detail: string|null, in: int, out: int, balance: int}
 */
final class FundBalances
{
    /**
     * Cada fondo en el período: saldo al empezar, lo que entró y salió, y el saldo al terminar. Los
     * fondos que arrancan después del período no entran.
     *
     * @return list<Balance>
     */
    public static function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $before = self::flows(null, $from->subDay());
        $during = self::flows($from, $to);
        $lines = [];

        foreach (self::funds() as $fund) {
            if ($fund->starts_on->greaterThan($to)) {
                continue;
            }

            $prior = $before[$fund->id] ?? self::zero();
            $flow = $during[$fund->id] ?? self::zero();
            $opening = $fund->opening_balance + self::net($prior);

            $lines[] = [
                'id' => $fund->id,
                'name' => $fund->name,
                'target' => $fund->target,
                'is_active' => $fund->is_active,
                'starts_on' => $fund->starts_on->toDateString(),
                'opening' => $opening,
                ...$flow,
                'closing' => $opening + self::net($flow),
            ];
        }

        return $lines;
    }

    /**
     * El saldo de cada fondo a una fecha (hoy, para la pantalla y para no dejarlo en negativo).
     *
     * @return array<int, int> id del fondo → centavos
     */
    public static function current(CarbonImmutable $today): array
    {
        $flows = self::flows(null, $today);
        $balances = [];

        foreach (self::funds() as $fund) {
            $balances[$fund->id] = $fund->opening_balance + self::net($flows[$fund->id] ?? self::zero());
        }

        return $balances;
    }

    /**
     * Los movimientos de un fondo en el período, con el saldo después de cada uno.
     *
     * @return array{opening: int, closing: int, rows: list<Row>}
     */
    public static function ledger(Fund $fund, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $opening = (int) (collect(self::period($from, $to))->firstWhere('id', $fund->id)['opening'] ?? $fund->opening_balance);
        $start = $fund->starts_on->greaterThan($from) ? $fund->starts_on : $from;
        $range = [$start->toDateString(), $to->toDateString()];
        $units = array_column(app(ListBillableUnits::class)->handle(), 'code', 'id');
        /** @var list<Row> $rows */
        $rows = [];

        $income = self::income()->where('fund_accounts.fund_id', $fund->id)->whereBetween('payments.paid_on', $range)
            ->groupBy('payments.id', 'payments.paid_on', 'payments.receipt_number', 'payments.unit_id', 'accounts.code', 'accounts.name')
            ->selectRaw('payments.id, payments.paid_on, payments.receipt_number, payments.unit_id, accounts.code, accounts.name, sum(payment_allocations.amount)::bigint as amount')
            ->toBase()->get();

        foreach ($income as $row) {
            $rows[] = ['date' => CarbonImmutable::parse((string) $row->paid_on)->toDateString(), 'kind' => 'payment', 'id' => (int) $row->id,
                'label' => __('Abono :number · :unit', ['number' => ReceiptNumber::format((int) $row->receipt_number), 'unit' => $units[(int) $row->unit_id] ?? '—']),
                'detail' => $row->code.' · '.$row->name, 'in' => (int) $row->amount, 'out' => 0, 'balance' => 0];
        }

        foreach (Expense::query()->where('fund_id', $fund->id)->whereNull('voided_at')->whereBetween('spent_on', $range)->get() as $expense) {
            $rows[] = ['date' => $expense->spent_on->toDateString(), 'kind' => 'expense', 'id' => $expense->id,
                'label' => __('Egreso :number', ['number' => $expense->label()]), 'detail' => $expense->description, 'in' => 0, 'out' => $expense->amount, 'balance' => 0];
        }

        foreach (FundTransfer::query()->valid()->where('fund_id', $fund->id)->whereBetween('transferred_on', $range)->get() as $transfer) {
            $incoming = $transfer->direction === 'in';
            $rows[] = ['date' => $transfer->transferred_on->toDateString(), 'kind' => 'transfer', 'id' => $transfer->id,
                'label' => $incoming ? __('Apartado del saldo libre') : __('Vuelve al saldo libre'),
                'detail' => $transfer->reason, 'in' => $incoming ? $transfer->amount : 0, 'out' => $incoming ? 0 : $transfer->amount, 'balance' => 0];
        }

        usort($rows, fn (array $a, array $b): int => [$a['date'], $a['kind'], $a['id']] <=> [$b['date'], $b['kind'], $b['id']]);
        $balance = $opening;

        foreach ($rows as $i => $row) {
            $balance += $row['in'] - $row['out'];
            $rows[$i]['balance'] = $balance;
        }

        return ['opening' => $opening, 'closing' => $balance, 'rows' => $rows];
    }

    /**
     * Lo cobrado de las cuentas de cada fondo mientras lo alimentaban y desde que arrancó.
     *
     * @return Builder<PaymentAllocation>
     */
    private static function income(): Builder
    {
        return PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->join('charges', 'charges.id', '=', 'payment_allocations.charge_id')
            ->join('accounts', 'accounts.id', '=', 'charges.account_id')
            ->join('fund_accounts', 'fund_accounts.account_id', '=', 'charges.account_id')
            ->join('funds', 'funds.id', '=', 'fund_accounts.fund_id')
            ->whereColumn('payments.paid_on', '>=', 'fund_accounts.since')
            ->where(fn ($query) => $query->whereNull('fund_accounts.until')->orWhereColumn('payments.paid_on', '<', 'fund_accounts.until'))
            ->whereColumn('payments.paid_on', '>=', 'funds.starts_on');
    }

    /**
     * Lo que entró y salió de cada fondo entre dos fechas (sin `from`: desde el principio).
     *
     * @return array<int, Flows>
     */
    private static function flows(?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $flows = [];
        $add = function (Collection $rows, string $key) use (&$flows): void {
            foreach ($rows as $row) {
                $id = (int) data_get($row, 'fund_id');
                $flows[$id] ??= self::zero();
                $flows[$id][$key] += (int) data_get($row, 'amount');
            }
        };
        $between = fn (string $column) => fn ($query) => $query->where($column, '<=', $to->toDateString())
            ->when($from !== null, fn ($q) => $q->where($column, '>=', $from?->toDateString()));

        $add(self::income()->where($between('payments.paid_on'))->groupBy('fund_accounts.fund_id')
            ->selectRaw('fund_accounts.fund_id, sum(payment_allocations.amount)::bigint as amount')->toBase()->get(), 'income');
        $add(Expense::query()->whereNull('expenses.voided_at')->whereNotNull('expenses.fund_id')
            ->join('funds', 'funds.id', '=', 'expenses.fund_id')->whereColumn('expenses.spent_on', '>=', 'funds.starts_on')
            ->where($between('expenses.spent_on'))->groupBy('expenses.fund_id')
            ->selectRaw('expenses.fund_id, sum(expenses.amount)::bigint as amount')->toBase()->get(), 'expenses');

        foreach (['in' => 'transfers_in', 'out' => 'transfers_out'] as $direction => $key) {
            $add(FundTransfer::query()->valid()->where('fund_transfers.direction', $direction)
                ->join('funds', 'funds.id', '=', 'fund_transfers.fund_id')->whereColumn('fund_transfers.transferred_on', '>=', 'funds.starts_on')
                ->where($between('fund_transfers.transferred_on'))->groupBy('fund_transfers.fund_id')
                ->selectRaw('fund_transfers.fund_id, sum(fund_transfers.amount)::bigint as amount')->toBase()->get(), $key);
        }

        /** @var array<int, Flows> $flows */
        return $flows;
    }

    /** @return Collection<int, Fund> */
    private static function funds(): Collection
    {
        return Fund::query()->orderByDesc('is_active')->orderBy('name')->get();
    }

    /** @param Flows $flow */
    private static function net(array $flow): int
    {
        return $flow['income'] - $flow['expenses'] + $flow['transfers_in'] - $flow['transfers_out'];
    }

    /** @return Flows */
    private static function zero(): array
    {
        return ['income' => 0, 'expenses' => 0, 'transfers_in' => 0, 'transfers_out' => 0];
    }
}
