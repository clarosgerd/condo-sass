<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Models\PaymentIntent;
use Carbon\CarbonImmutable;

/**
 * W3 (PAY-07): los cobros por día, para comparar con el extracto del banco. Los QR van en el día que se
 * generaron y el dinero en el día que entró, en la hora del condominio. Los días sin nada no salen.
 *
 * `received` es todo lo que entró y siempre es la suma de los otros cuatro montos.
 */
final class SummarizeIntents
{
    /**
     * @return list<array{day: string, generated: int, unpaid: int, payments: int, received: int, registered: int, review: int, to_refund: int, refunded: int}> del día más nuevo al más viejo
     */
    public function handle(string $purpose, CarbonImmutable $from, CarbonImmutable $to, string $timezone): array
    {
        $start = CarbonImmutable::parse($from->toDateString(), $timezone)->utc();
        $end = CarbonImmutable::parse($to->toDateString(), $timezone)->addDay()->utc();
        $days = [];
        $empty = ['generated' => 0, 'unpaid' => 0, 'payments' => 0, 'received' => 0, 'registered' => 0, 'review' => 0, 'to_refund' => 0, 'refunded' => 0];

        $generated = PaymentIntent::query()->where('purpose', $purpose)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw("to_char(created_at AT TIME ZONE ?, 'YYYY-MM-DD') AS day", [$timezone])
            ->selectRaw("count(*) AS generated, count(*) FILTER (WHERE status IN ('expired', 'cancelled')) AS unpaid")
            ->groupByRaw('1')->toBase()->get();

        $received = PaymentIntent::query()->where('purpose', $purpose)
            ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
            ->selectRaw("to_char(paid_at AT TIME ZONE ?, 'YYYY-MM-DD') AS day", [$timezone])
            ->selectRaw(<<<'SQL'
                count(*) AS payments,
                sum(paid_amount) AS received,
                coalesce(sum(paid_amount) FILTER (WHERE status = 'paid' OR resolution = 'applied'), 0) AS registered,
                coalesce(sum(paid_amount) FILTER (WHERE status = 'mismatch' AND resolution IS NULL), 0) AS review,
                coalesce(sum(paid_amount) FILTER (WHERE resolution = 'refund'), 0) AS to_refund,
                coalesce(sum(paid_amount) FILTER (WHERE resolution = 'refunded'), 0) AS refunded
                SQL)
            ->groupByRaw('1')->toBase()->get();

        foreach ([$generated, $received] as $rows) {
            foreach ($rows as $row) {
                $values = (array) $row;
                $day = (string) $values['day'];
                $days[$day] ??= ['day' => $day, ...$empty];

                foreach (array_keys($empty) as $key) {
                    $days[$day][$key] += (int) ($values[$key] ?? 0);
                }
            }
        }

        krsort($days);

        return array_values($days);
    }
}
