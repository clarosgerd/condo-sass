<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use Carbon\CarbonImmutable;

/**
 * @internal H4 (BIL-14): estado de cuenta de una vivienda entre dos fechas, sacado del libro.
 *
 * - Saldo inicial: la suma de los asientos de antes del primer día (débitos menos créditos).
 * - Movimientos: los asientos del período agrupados por lo que los originó y por día. Un abono deja
 *   un asiento por cada cargo que cubrió más el saldo a favor: en el estado de cuenta es una línea.
 *   Pasar un saldo a favor de EXPEN a otra cuenta suma cero para la vivienda y no se muestra.
 * - Saldo final: el inicial más los movimientos. Es lo que dice el libro al cierre del período.
 * - Después: lo asentado con fecha posterior al cierre (por ejemplo, cargos de un período que todavía
 *   no empezó, que se asientan el primer día del período). Saldo final + después = saldo del libro.
 *
 * Los días son los del condominio. Positivo: la vivienda debe; negativo: tiene saldo a favor.
 */
final class AccountStatement
{
    /**
     * @return array{opening: int, closing: int, debits: int, credits: int, after: int, movements: list<array{date: string, kind: string, description: string, debit: int, credit: int, balance: int}>}
     */
    public static function forUnit(int $unitId, CarbonImmutable $from, CarbonImmutable $to, string $timezone): array
    {
        $start = CarbonImmutable::parse($from->toDateString(), $timezone)->utc();
        $end = CarbonImmutable::parse($to->toDateString(), $timezone)->addDay()->utc();
        $signed = "CASE WHEN direction = 'debit' THEN amount ELSE -amount END";

        $opening = (int) LedgerEntry::query()
            ->where('unit_id', $unitId)
            ->where('occurred_at', '<', $start)
            ->selectRaw("COALESCE(SUM({$signed}), 0) AS balance")
            ->value('balance');

        $after = (int) LedgerEntry::query()
            ->where('unit_id', $unitId)
            ->where('occurred_at', '>=', $end)
            ->selectRaw("COALESCE(SUM({$signed}), 0) AS balance")
            ->value('balance');

        $day = 'date(occurred_at AT TIME ZONE ?)';
        $groups = LedgerEntry::query()
            ->where('unit_id', $unitId)
            ->where('occurred_at', '>=', $start)
            ->where('occurred_at', '<', $end)
            ->selectRaw("{$day} AS day, source_type, source_id, (reversal_of IS NOT NULL) AS is_reversal", [$timezone])
            // Por posición: con la zona como parámetro, Postgres no ve que el GROUP BY es la misma expresión.
            ->groupByRaw('1, 2, 3, 4')
            ->selectRaw("SUM({$signed})::bigint AS net, MIN(id) AS first_id")
            ->orderBy('day')->orderBy('first_id')
            ->toBase()
            ->get()
            ->filter(fn (object $group): bool => (int) $group->net !== 0)
            ->values();

        $ids = fn (LedgerSource $source): array => $groups->where('source_type', $source->value)->pluck('source_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
        $charges = Charge::query()->with('account:id,code')->whereKey($ids(LedgerSource::Charge))->get()->keyBy('id');
        $payments = Payment::query()->whereKey($ids(LedgerSource::Payment))->get()->keyBy('id');
        $refunds = Refund::query()->whereKey($ids(LedgerSource::Refund))->get()->keyBy('id');

        $balance = $opening;
        $debits = 0;
        $credits = 0;
        $movements = [];

        foreach ($groups as $group) {
            $net = (int) $group->net;
            $sourceId = (int) $group->source_id;
            $balance += $net;
            $debits += max($net, 0);
            $credits += max(-$net, 0);

            [$kind, $description] = match ($group->source_type) {
                LedgerSource::Charge->value => self::describeCharge($charges->get($sourceId), (bool) $group->is_reversal),
                LedgerSource::Payment->value => ['payment', ($payment = $payments->get($sourceId)) === null
                    ? __('Abono')
                    : __('Abono N.º :number · :method', ['number' => $payment->receiptLabel(), 'method' => $payment->method->label()])],
                default => ['refund', ($refund = $refunds->get($sourceId)) === null
                    ? __('Reintegro')
                    : __('Reintegro · :reason', ['reason' => $refund->reason])],
            };

            $movements[] = [
                'date' => (string) $group->day,
                'kind' => $kind,
                'description' => $description,
                'debit' => max($net, 0),
                'credit' => max(-$net, 0),
                'balance' => $balance,
            ];
        }

        return [
            'opening' => $opening,
            'closing' => $balance,
            'debits' => $debits,
            'credits' => $credits,
            'after' => $after,
            'movements' => $movements,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function describeCharge(?Charge $charge, bool $reversal): array
    {
        $label = $charge === null ? __('Cargo') : $charge->account->code.' · '.$charge->concept;

        return $reversal ? ['void', __('Anulación: :charge', ['charge' => $label])] : ['charge', $label];
    }
}
