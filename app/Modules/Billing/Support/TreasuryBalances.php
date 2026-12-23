<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Models\TreasuryTransfer;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * @internal CJ1 (CAJ-04): saldos y movimientos de cada caja, por caja (por fecha del movimiento).
 *
 * - Entra: los abonos y los traspasos que llegan. Sale: los egresos sin anular, los reintegros y los
 *   traspasos que salen (sin anular).
 * - El saldo es el real: incluye las garantías en custodia, que también están en la caja.
 * - Una caja con saldo inicial cuenta desde esa fecha: lo anterior ya está en el saldo inicial.
 *
 * @phpstan-type Flows array{in: int, out: int, transfers_in: int, transfers_out: int}
 * @phpstan-type Balance array{id: int, name: string, kind: string, collection: bool, is_active: bool, opening_on: string|null, opening: int, in: int, out: int, transfers_in: int, transfers_out: int, closing: int}
 */
final class TreasuryBalances
{
    /**
     * Cada caja en el período: saldo al empezar, lo que entró y salió, y el saldo al terminar.
     * Las cajas con saldo inicial posterior al período no entran.
     *
     * @return list<Balance>
     */
    public static function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $before = self::flows(null, $from->subDay());
        $during = self::flows($from, $to);
        $lines = [];

        foreach (Treasuries::all() as $treasury) {
            if ($treasury->opening_on !== null && $treasury->opening_on->greaterThan($to)) {
                continue;
            }

            $prior = $before[$treasury->id] ?? self::zero();
            $flow = $during[$treasury->id] ?? self::zero();
            $opening = $treasury->opening_balance + $prior['in'] - $prior['out'] + $prior['transfers_in'] - $prior['transfers_out'];

            $lines[] = [
                'id' => $treasury->id,
                'name' => $treasury->name,
                'kind' => $treasury->kind->value,
                'collection' => $treasury->isCollection(),
                'is_active' => $treasury->is_active,
                'opening_on' => $treasury->opening_on?->toDateString(),
                'opening' => $opening,
                ...$flow,
                'closing' => $opening + $flow['in'] - $flow['out'] + $flow['transfers_in'] - $flow['transfers_out'],
            ];
        }

        return $lines;
    }

    /**
     * El saldo de hoy de cada caja.
     *
     * @return array<int, int> id de la caja → centavos
     */
    public static function current(CarbonImmutable $today): array
    {
        $flows = self::flows(null, $today);
        $balances = [];

        foreach (Treasuries::all() as $treasury) {
            $flow = $flows[$treasury->id] ?? self::zero();
            $balances[$treasury->id] = $treasury->opening_balance + $flow['in'] - $flow['out'] + $flow['transfers_in'] - $flow['transfers_out'];
        }

        return $balances;
    }

    /**
     * Los movimientos de una caja en el período, con el saldo después de cada uno.
     *
     * @return array{opening: int, closing: int, rows: list<array{date: string, kind: string, id: int, label: string, detail: string|null, in: int, out: int, balance: int}>}
     */
    public static function ledger(Treasury $treasury, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = self::start($treasury, $from);
        $opening = collect(self::period($from, $to))->firstWhere('id', $treasury->id)['opening'] ?? $treasury->opening_balance;
        $range = [$start->toDateString(), $to->toDateString()];
        $units = array_column(app(ListBillableUnits::class)->handle(), 'code', 'id');
        $unit = fn (int $id): string => $units[$id] ?? '—';
        $rows = [];

        foreach (Payment::query()->where('treasury_id', $treasury->id)->whereBetween('paid_on', $range)->get() as $payment) {
            $rows[] = ['date' => $payment->paid_on->toDateString(), 'kind' => 'payment', 'id' => $payment->id,
                'label' => __('Abono :number · :unit', ['number' => ReceiptNumber::format($payment->receipt_number), 'unit' => $unit($payment->unit_id)]),
                'detail' => $payment->method->label(), 'in' => $payment->amount, 'out' => 0];
        }

        foreach (Refund::query()->where('treasury_id', $treasury->id)->whereBetween('refunded_on', $range)->get() as $refund) {
            $rows[] = ['date' => $refund->refunded_on->toDateString(), 'kind' => 'refund', 'id' => $refund->id,
                'label' => __('Reintegro · :unit', ['unit' => $unit($refund->unit_id)]), 'detail' => $refund->reason, 'in' => 0, 'out' => $refund->amount];
        }

        foreach (Expense::query()->where('treasury_id', $treasury->id)->whereNull('voided_at')->whereBetween('spent_on', $range)->get() as $expense) {
            $rows[] = ['date' => $expense->spent_on->toDateString(), 'kind' => 'expense', 'id' => $expense->id,
                'label' => __('Egreso :number', ['number' => $expense->label()]), 'detail' => $expense->description, 'in' => 0, 'out' => $expense->amount];
        }

        $transfers = TreasuryTransfer::query()->valid()->with(['from:id,name', 'to:id,name'])
            ->where(fn ($query) => $query->where('from_treasury_id', $treasury->id)->orWhere('to_treasury_id', $treasury->id))
            ->whereBetween('transferred_on', $range)->get();

        foreach ($transfers as $transfer) {
            $incoming = $transfer->to_treasury_id === $treasury->id;
            $rows[] = ['date' => $transfer->transferred_on->toDateString(), 'kind' => 'transfer', 'id' => $transfer->id,
                'label' => $incoming ? __('Traspaso desde :name', ['name' => $transfer->from->name]) : __('Traspaso a :name', ['name' => $transfer->to->name]),
                'detail' => $transfer->reference, 'in' => $incoming ? $transfer->amount : 0, 'out' => $incoming ? 0 : $transfer->amount];
        }

        usort($rows, fn (array $a, array $b): int => [$a['date'], $a['kind'], $a['id']] <=> [$b['date'], $b['kind'], $b['id']]);
        $balance = $opening;

        foreach ($rows as $i => $row) {
            $balance += $row['in'] - $row['out'];
            $rows[$i]['balance'] = $balance;
        }

        /** @var list<array{date: string, kind: string, id: int, label: string, detail: string|null, in: int, out: int, balance: int}> $rows */
        return ['opening' => $opening, 'closing' => $balance, 'rows' => $rows];
    }

    /** Desde cuándo cuenta una caja en un período: su saldo inicial, si es posterior al inicio. */
    private static function start(Treasury $treasury, CarbonImmutable $from): CarbonImmutable
    {
        return $treasury->opening_on !== null && $treasury->opening_on->greaterThan($from) ? $treasury->opening_on : $from;
    }

    /**
     * Lo que entró y salió de cada caja entre dos fechas (sin `from`: desde el principio), a partir
     * del saldo inicial de cada una.
     *
     * @return array<int, Flows>
     */
    private static function flows(?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $openings = Treasury::query()->pluck('opening_on', 'id');
        $flows = [];
        $add = function (Collection $rows, string $key) use (&$flows): void {
            foreach ($rows as $row) {
                $id = (int) data_get($row, 'treasury_id');
                $flows[$id] ??= self::zero();
                $flows[$id][$key] += (int) data_get($row, 'amount');
            }
        };
        $sum = function ($query, string $treasuryColumn, string $dateColumn) use ($from, $to, $openings): Collection {
            $query->where($dateColumn, '<=', $to->toDateString())
                ->when($from !== null, fn ($q) => $q->where($dateColumn, '>=', $from?->toDateString()))
                ->where(function ($q) use ($openings, $treasuryColumn, $dateColumn): void {
                    foreach ($openings as $id => $openingOn) {
                        $q->orWhere(fn ($inner) => $inner->where($treasuryColumn, $id)
                            ->when($openingOn !== null, fn ($w) => $w->where($dateColumn, '>=', CarbonImmutable::parse((string) $openingOn)->toDateString())));
                    }
                });

            return $query->groupBy($treasuryColumn)->selectRaw($treasuryColumn.' as treasury_id, sum(amount)::bigint as amount')->toBase()->get();
        };

        if ($openings->isEmpty()) {
            return [];
        }

        $add($sum(Payment::query(), 'treasury_id', 'paid_on'), 'in');
        $add($sum(Refund::query(), 'treasury_id', 'refunded_on'), 'out');
        $add($sum(Expense::query()->whereNull('voided_at'), 'treasury_id', 'spent_on'), 'out');
        $add($sum(TreasuryTransfer::query()->valid(), 'to_treasury_id', 'transferred_on'), 'transfers_in');
        $add($sum(TreasuryTransfer::query()->valid(), 'from_treasury_id', 'transferred_on'), 'transfers_out');

        /** @var array<int, Flows> $flows */
        return $flows;
    }

    /** @return Flows */
    private static function zero(): array
    {
        return ['in' => 0, 'out' => 0, 'transfers_in' => 0, 'transfers_out' => 0];
    }
}
