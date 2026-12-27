<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Enums\RoundStatus;
use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\RoundScan;
use App\Modules\Access\Models\RoundSchedule;
use Carbon\CarbonImmutable;

/**
 * RD1 (ACC-17): las vueltas de una ronda y por qué puntos se pasó en cada una.
 *
 * Una ronda de 22:00 a 06:00 cada 120 minutos tiene, el día que empieza, cuatro vueltas: 22–24, 0–2,
 * 2–4 y 4–6. La última se corta en ends_at. Los días son los del comienzo (1 = lunes). Las horas son
 * de pared del condominio; las vueltas salen en UTC.
 */
final class RoundSlots
{
    /**
     * Las vueltas que empiezan los días de $from a $to (fechas del condominio, inclusive).
     *
     * @return list<array{start: CarbonImmutable, end: CarbonImmutable}>
     */
    public static function between(RoundSchedule $schedule, CarbonImmutable $from, CarbonImmutable $to, string $timezone): array
    {
        $slots = [];
        $day = CarbonImmutable::parse($from->toDateString(), $timezone);
        $last = CarbonImmutable::parse($to->toDateString(), $timezone);

        while ($day->lessThanOrEqualTo($last)) {
            if (in_array($day->isoWeekday(), $schedule->days, true)) {
                $start = CarbonImmutable::parse($day->toDateString().' '.$schedule->starts_at, $timezone);
                $end = CarbonImmutable::parse($day->toDateString().' '.$schedule->ends_at, $timezone);

                if ($end->lessThanOrEqualTo($start)) {
                    $end = $end->addDay();
                }

                for ($at = $start; $at->lessThan($end); $at = $at->addMinutes($schedule->every_minutes)) {
                    $slotEnd = $at->addMinutes($schedule->every_minutes);
                    $slots[] = ['start' => $at->utc(), 'end' => ($slotEnd->greaterThan($end) ? $end : $slotEnd)->utc()];
                }
            }

            $day = $day->addDay();
        }

        return $slots;
    }

    /**
     * Por cuáles de sus puntos activos se pasó en una vuelta.
     *
     * @param  array<int, string>|null  $names  id => nombre de los puntos activos (si ya se buscaron)
     * @return array{status: RoundStatus, expected: int, done: int, missing: list<string>, scanned: list<int>}
     */
    public static function progress(RoundSchedule $schedule, CarbonImmutable $start, CarbonImmutable $end, ?array $names = null): array
    {
        $names ??= RoundCheckpoint::query()->where('is_active', true)->pluck('name', 'id')->all();
        $expected = array_values(array_filter($schedule->checkpoint_ids, fn (int $id): bool => isset($names[$id])));

        $scanned = $expected === [] ? [] : array_map('intval', RoundScan::query()
            ->whereIn('checkpoint_id', $expected)
            ->where('scanned_at', '>=', $start)->where('scanned_at', '<', $end)
            ->distinct()->pluck('checkpoint_id')->all());

        $missing = array_values(array_map(fn (int $id): string => $names[$id], array_diff($expected, $scanned)));

        return [
            'status' => RoundStatus::of(count($scanned), count($expected)),
            'expected' => count($expected),
            'done' => count($scanned),
            'missing' => $missing,
            'scanned' => array_values($scanned),
        ];
    }
}
