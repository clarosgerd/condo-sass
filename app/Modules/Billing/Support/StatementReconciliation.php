<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;

/**
 * @internal CO2b (CON-05): si un extracto cuadra con el sistema, a su última fecha.
 *
 * El saldo del banco tiene que dar el saldo de la cuenta en el sistema
 * - menos lo que está **en tránsito**: movimientos hasta esa fecha que el banco todavía no muestra
 *   (sin línea, desde el primer extracto de la cuenta, o cruzados con una línea posterior, como un
 *   cheque que se cobró después);
 * - más lo que el banco ya tiene y el sistema registró **después** (cruzado con una línea hasta esa
 *   fecha, pero con fecha posterior);
 * - más las líneas que **no corresponden** hasta esa fecha (un error del banco y su reversión se
 *   anulan entre sí).
 *
 * Se cierra cuando no hay líneas de la cuenta por revisar hasta esa fecha y la diferencia es cero.
 *
 * @phpstan-import-type Movement from StatementMovements
 *
 * @phpstan-type Item array{date: string, label: string, detail: string|null, amount: int}
 * @phpstan-type Result array{bank: int, system: int|null, transit: list<Item>, transit_total: int, later: list<Item>, later_total: int, ignored: list<Item>, ignored_total: int, unresolved: int, difference: int|null, balanced: bool}
 */
final class StatementReconciliation
{
    /** @return Result */
    public static function for(BankStatement $statement): array
    {
        $treasury = $statement->treasury;
        $to = $statement->period_to->toDateString();
        $start = BankStatement::query()->where('treasury_id', $treasury->id)->min('period_from');
        $start = is_string($start) ? substr($start, 0, 10) : $statement->period_from->toDateString();

        $system = $treasury->opening_on !== null && $treasury->opening_on->toDateString() <= $to
            ? (TreasuryBalances::current($statement->period_to)[$treasury->id] ?? 0)
            : null;

        $lines = BankStatementLine::query()->where('treasury_id', $treasury->id)->where('posted_on', '<=', $to)
            ->orderBy('posted_on')->orderBy('row')->get(['id', 'posted_on', 'description', 'note', 'amount', 'status']);
        $posted = BankStatementLine::query()->where('treasury_id', $treasury->id)->pluck('posted_on', 'id')
            ->map(fn (mixed $date): string => substr((string) $date, 0, 10));

        // El detalle: la referencia (lo que se busca en el banco) y la descripción.
        $item = fn (array $movement): array => ['date' => $movement['date'], 'label' => $movement['label'], 'amount' => $movement['amount'],
            'detail' => implode(' · ', array_unique(array_filter([$movement['reference'], $movement['detail']], fn (?string $text): bool => $text !== null && $text !== ''))) ?: null];
        $transit = [];
        $later = [];

        foreach (StatementMovements::all($treasury) as $movement) {
            $lineDate = $movement['line_id'] === null ? null : ($posted[$movement['line_id']] ?? null);

            if ($movement['date'] <= $to && (($lineDate === null && $movement['date'] >= $start) || ($lineDate !== null && $lineDate > $to))) {
                $transit[] = $item($movement);
            } elseif ($movement['date'] > $to && $lineDate !== null && $lineDate <= $to) {
                $later[] = $item($movement);
            }
        }

        $ignored = array_values($lines->where('status', 'ignored')->map(fn (BankStatementLine $line): array => [
            'date' => $line->posted_on->toDateString(), 'label' => $line->description, 'detail' => $line->note, 'amount' => $line->amount,
        ])->all());

        $sum = fn (array $items): int => array_sum(array_column($items, 'amount'));
        $difference = $system === null ? null : $statement->closing_balance - ($system - $sum($transit) + $sum($later) + $sum($ignored));
        $unresolved = $lines->whereIn('status', StatementMatches::OPEN)->count();

        return [
            'bank' => $statement->closing_balance,
            'system' => $system,
            'transit' => $transit,
            'transit_total' => $sum($transit),
            'later' => $later,
            'later_total' => $sum($later),
            'ignored' => $ignored,
            'ignored_total' => $sum($ignored),
            'unresolved' => $unresolved,
            'difference' => $difference,
            'balanced' => $difference === 0 && $unresolved === 0,
        ];
    }

    /**
     * La del cierre si el extracto está cerrado; si no, la de hoy.
     *
     * @return Result
     */
    public static function current(BankStatement $statement): array
    {
        /** @var Result|null $saved */
        $saved = $statement->isClosed() ? $statement->reconciliation : null;

        return $saved ?? self::for($statement);
    }
}
