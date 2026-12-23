<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

use Carbon\CarbonImmutable;

/**
 * @internal PE4 (PER-08): la asistencia de un período en el condominio activo, sumando `AttendanceDay`
 * día por día.
 *
 * - Cubierto: el turno tuvo entrada (presente o tarde). Sin cubrir: nadie vino (ausente) o la persona
 *   faltaba y nadie la cubría (justificada). Lo que todavía no empezó no cuenta.
 * - `people` va por quien cumplía el turno (el reemplazo, si lo había); `positions` y `days` no llevan
 *   nombres: son lo que ve el directorio.
 */
final class AttendanceReport
{
    public const int MAX_DAYS = 62;

    /**
     * @return array{
     *     totals: array<string, int>,
     *     people: list<array<string, mixed>>,
     *     positions: list<array<string, mixed>>,
     *     days: list<array{date: string, shifts: int, covered: int, uncovered: int}>
     * }
     */
    public static function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $totals = self::empty();
        $people = [];
        $names = [];
        $positions = [];
        $days = [];

        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $counted = ['shifts' => 0, 'covered' => 0, 'uncovered' => 0];

            foreach (AttendanceDay::build($day)['rows'] as $row) {
                if ($row['status'] === 'pending') {
                    continue;
                }

                $memberId = (int) $row['member_id'];
                $position = (string) $row['position_label'];
                $names[$memberId] = (string) $row['name'];
                $totals = self::add($totals, $row);
                $people[$memberId] = self::add($people[$memberId] ?? self::empty(), $row);
                $positions[$position] = self::add($positions[$position] ?? self::empty(), $row);
                $counted['shifts']++;
                $counted[in_array($row['status'], ['present', 'late'], true) ? 'covered' : 'uncovered']++;
            }

            $days[] = ['date' => $day->toDateString(), ...$counted];
        }

        $rows = [];

        foreach ($people as $memberId => $counts) {
            $rows[] = ['member_id' => $memberId, 'name' => $names[$memberId], ...$counts];
        }

        usort($rows, fn (array $one, array $other): int => strcoll((string) $one['name'], (string) $other['name']));
        ksort($positions);
        $byPosition = [];

        foreach ($positions as $label => $counts) {
            $byPosition[] = ['position_label' => (string) $label, ...$counts];
        }

        return ['totals' => $totals, 'people' => $rows, 'positions' => $byPosition, 'days' => $days];
    }

    /**
     * El período pedido, entre el 1.º del mes y hoy si no viene, y nunca más largo que MAX_DAYS.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function period(mixed $from, mixed $to, CarbonImmutable $today): array
    {
        $end = self::date($to) ?? $today;
        $end = $end->greaterThan($today) ? $today : $end;
        $start = self::date($from) ?? $end->startOfMonth();
        $start = $start->greaterThan($end) ? $end : $start;

        if ($start->diffInDays($end) >= self::MAX_DAYS) {
            $start = $end->subDays(self::MAX_DAYS - 1);
        }

        return [$start, $end];
    }

    /**
     * @return array<string, int>
     */
    private static function empty(): array
    {
        return ['shifts' => 0, 'covered' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'early' => 0, 'late_minutes' => 0, 'worked_minutes' => 0];
    }

    /**
     * @param  array<string, int>  $bucket
     * @param  array<string, mixed>  $row
     * @return array<string, int>
     */
    private static function add(array $bucket, array $row): array
    {
        $bucket['shifts']++;
        $bucket[(string) $row['status']]++;

        if (in_array($row['status'], ['present', 'late'], true)) {
            $bucket['covered']++;
        }

        $bucket['early'] += $row['early'] ? 1 : 0;
        $bucket['late_minutes'] += (int) $row['late_minutes'];
        $bucket['worked_minutes'] += (int) ($row['worked_minutes'] ?? 0);

        return $bucket;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($value);
    }
}
