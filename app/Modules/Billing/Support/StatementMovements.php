<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\BankStatementMatch;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Models\TreasuryTransfer;
use Carbon\CarbonImmutable;

/**
 * @internal CO2 (CON-02 … CON-04): los movimientos del sistema en una cuenta bancaria (abonos,
 * reintegros, egresos sin anular y traspasos sin anular, los mismos del libro de la caja), con el
 * monto con signo visto desde la cuenta, su referencia y la línea del extracto que los explica, si
 * hay.
 *
 * @phpstan-type Movement array{type: string, id: int, date: string, amount: int, label: string, detail: string|null, reference: string|null, line_id: int|null, proposed: bool}
 */
final class StatementMovements
{
    public const array TYPES = ['payment', 'refund', 'expense', 'transfer'];

    /** Desde cuándo mirar sin límite: antes de cualquier saldo inicial. */
    private const string EVER = '2000-01-01';

    /**
     * @return list<Movement>
     */
    public static function between(Treasury $treasury, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($from->greaterThan($to)) {
            return [];
        }

        $rows = TreasuryBalances::ledger($treasury, $from, $to)['rows'];
        $ids = [];

        foreach ($rows as $row) {
            $ids[$row['kind']][] = $row['id'];
        }

        $references = [
            'payment' => Payment::query()->whereIn('id', $ids['payment'] ?? [])->pluck('reference', 'id')->all(),
            'refund' => Refund::query()->whereIn('id', $ids['refund'] ?? [])->pluck('reference', 'id')->all(),
            'expense' => Expense::query()->whereIn('id', $ids['expense'] ?? [])->pluck('reference', 'id')->all(),
            'transfer' => TreasuryTransfer::query()->whereIn('id', $ids['transfer'] ?? [])->pluck('reference', 'id')->all(),
        ];
        $matches = BankStatementMatch::query()->with('line:id,status')->where('treasury_id', $treasury->id)->get()
            ->keyBy(fn (BankStatementMatch $match): string => self::key($match->movement_type, $match->movement_id));

        return array_map(function (array $row) use ($references, $matches): array {
            $match = $matches->get(self::key($row['kind'], $row['id']));

            return [
                'type' => $row['kind'],
                'id' => $row['id'],
                'date' => $row['date'],
                'amount' => $row['in'] - $row['out'],
                'label' => $row['label'],
                'detail' => $row['detail'],
                'reference' => $references[$row['kind']][$row['id']] ?? null,
                'line_id' => $match?->bank_statement_line_id,
                'proposed' => $match !== null && $match->line->status === 'proposed',
            ];
        }, $rows);
    }

    /**
     * Todos los movimientos de la cuenta, desde su saldo inicial (o desde siempre).
     *
     * @return list<Movement>
     */
    public static function all(Treasury $treasury): array
    {
        return self::between($treasury, CarbonImmutable::parse(self::EVER), CarbonImmutable::parse('2100-12-31'));
    }

    /**
     * Un movimiento de la cuenta, o null si no es de ella o está anulado.
     *
     * @return Movement|null
     */
    public static function find(Treasury $treasury, string $type, int $id): ?array
    {
        $date = match ($type) {
            'payment' => Payment::query()->whereKey($id)->where('treasury_id', $treasury->id)->value('paid_on'),
            'refund' => Refund::query()->whereKey($id)->where('treasury_id', $treasury->id)->value('refunded_on'),
            'expense' => Expense::query()->whereKey($id)->where('treasury_id', $treasury->id)->whereNull('voided_at')->value('spent_on'),
            'transfer' => TreasuryTransfer::query()->valid()->whereKey($id)
                ->where(fn ($query) => $query->where('from_treasury_id', $treasury->id)->orWhere('to_treasury_id', $treasury->id))->value('transferred_on'),
            default => null,
        };

        if ($date === null) {
            return null;
        }

        $day = CarbonImmutable::parse(is_string($date) ? $date : $date->toDateString());

        foreach (self::between($treasury, $day, $day) as $movement) {
            if ($movement['type'] === $type && $movement['id'] === $id) {
                return $movement;
            }
        }

        // Antes del saldo inicial de la caja: no está en su libro.
        return null;
    }

    public static function key(string $type, int $id): string
    {
        return $type.':'.$id;
    }
}
