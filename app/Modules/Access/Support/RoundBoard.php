<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Enums\RoundStatus;
use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\RoundResult;
use App\Modules\Access\Models\RoundScan;
use App\Modules\Access\Models\RoundSchedule;
use Carbon\CarbonImmutable;

/**
 * RD1 (ACC-17): lo que muestran las pantallas de rondas.
 *
 * - desk(): para el guardia, las vueltas en curso con sus puntos (hechos o no) y los puntos activos
 *   (con su token, para reconocerlos sin conexión).
 * - day(): para la administración, las vueltas de las rondas que empiezan ese día (una nocturna
 *   incluye las de después de medianoche): las cerradas como quedaron, las de ahora en curso y las
 *   que faltan por hacer; y las pasadas del día.
 */
final class RoundBoard
{
    /**
     * @return array{checkpoints: list<array{id: int, name: string, hint: string|null, token: string}>, current: list<array{schedule: string, start: string, end: string, checkpoints: list<array{id: int, name: string, done: bool}>}>}
     */
    public static function desk(string $timezone, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        $local = $now->setTimezone($timezone);
        $checkpoints = RoundCheckpoint::query()->where('is_active', true)->orderBy('name')->get();
        $names = $checkpoints->mapWithKeys(fn (RoundCheckpoint $checkpoint): array => [$checkpoint->id => $checkpoint->name])->all();
        $current = [];

        foreach (RoundSchedule::query()->where('is_active', true)->orderBy('starts_at')->orderBy('id')->get() as $schedule) {
            foreach (RoundSlots::between($schedule, $local->subDay(), $local, $timezone) as $slot) {
                if ($slot['start']->greaterThan($now) || $slot['end']->lessThanOrEqualTo($now)) {
                    continue;
                }

                $progress = RoundSlots::progress($schedule, $slot['start'], $slot['end'], $names);
                $current[] = [
                    'schedule' => $schedule->name,
                    'start' => $slot['start']->toIso8601String(),
                    'end' => $slot['end']->toIso8601String(),
                    'checkpoints' => array_map(fn (int $id): array => [
                        'id' => $id,
                        'name' => $names[$id],
                        'done' => in_array($id, $progress['scanned'], true),
                    ], array_values(array_filter($schedule->checkpoint_ids, fn (int $id): bool => isset($names[$id])))),
                ];
            }
        }

        return [
            'checkpoints' => array_values($checkpoints->map(fn (RoundCheckpoint $checkpoint): array => [
                'id' => $checkpoint->id,
                'name' => $checkpoint->name,
                'hint' => $checkpoint->hint,
                'token' => $checkpoint->token,
            ])->all()),
            'current' => $current,
        ];
    }

    /**
     * @return array{rounds: list<array{schedule: string, start: string, end: string, status: string, status_label: string, expected: int, done: int, missing: list<string>}>, scans: list<array{id: int, at: string, checkpoint: string, guard: string|null, latitude: string|null, longitude: string|null, accuracy_m: int|null, offline: bool}>}
     */
    public static function day(CarbonImmutable $day, string $timezone, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        $from = CarbonImmutable::parse($day->toDateString(), $timezone)->utc();
        $to = $from->addDay();
        $names = RoundCheckpoint::query()->where('is_active', true)->get()->mapWithKeys(fn (RoundCheckpoint $checkpoint): array => [$checkpoint->id => $checkpoint->name])->all();
        // Una ronda que cruza la medianoche es del día en que empieza: sus vueltas pueden ser del siguiente.
        $closed = RoundResult::query()->with('schedule')->where('slot_start', '>=', $from)->where('slot_start', '<', $to->addDay())->get()
            ->keyBy(fn (RoundResult $result): string => $result->schedule_id.'@'.CarbonImmutable::instance($result->slot_start)->utc()->toIso8601String());
        $rounds = [];

        foreach (RoundSchedule::query()->where('is_active', true)->orderBy('id')->get() as $schedule) {
            foreach (RoundSlots::between($schedule, $day, $day, $timezone) as $slot) {
                $key = $schedule->id.'@'.$slot['start']->toIso8601String();

                if (isset($closed[$key])) {
                    $result = $closed[$key];
                    $rounds[] = self::row($schedule->name, CarbonImmutable::instance($result->slot_start), CarbonImmutable::instance($result->slot_end), $result->status, $result->expected, $result->done, $result->missing);
                    unset($closed[$key]);

                    continue;
                }

                $status = RoundStatus::InProgress;
                $progress = ['expected' => count(array_filter($schedule->checkpoint_ids, fn (int $id): bool => isset($names[$id]))), 'done' => 0, 'missing' => []];

                if ($slot['start']->lessThanOrEqualTo($now)) {
                    $progress = RoundSlots::progress($schedule, $slot['start'], $slot['end'], $names);
                    // Terminó y el comando todavía no la cerró: ya se sabe cómo quedó.
                    $status = $slot['end']->lessThanOrEqualTo($now) ? $progress['status'] : RoundStatus::InProgress;
                }

                $rounds[] = self::row($schedule->name, $slot['start'], $slot['end'], $slot['start']->greaterThan($now) ? null : $status, $progress['expected'], $progress['done'], $progress['missing']);
            }
        }

        // Las de rondas pausadas, por el día de la vuelta.
        foreach ($closed->filter(fn (RoundResult $result): bool => ! $result->schedule->is_active && CarbonImmutable::instance($result->slot_start)->lessThan($to)) as $result) {
            $rounds[] = self::row($result->schedule->name, CarbonImmutable::instance($result->slot_start), CarbonImmutable::instance($result->slot_end), $result->status, $result->expected, $result->done, $result->missing);
        }

        usort($rounds, fn (array $a, array $b): int => [$a['start'], $a['schedule']] <=> [$b['start'], $b['schedule']]);

        $scans = array_values(RoundScan::query()->with(['checkpoint:id,name', 'scanner:id,name'])
            ->where('scanned_at', '>=', $from)->where('scanned_at', '<', $to)
            ->orderByDesc('scanned_at')->orderByDesc('id')->limit(200)->get()
            ->map(fn (RoundScan $scan): array => [
                'id' => $scan->id,
                'at' => $scan->scanned_at->toIso8601String(),
                'checkpoint' => $scan->checkpoint->name,
                'guard' => $scan->scanner?->name,
                'latitude' => $scan->latitude,
                'longitude' => $scan->longitude,
                'accuracy_m' => $scan->accuracy_m,
                'offline' => $scan->device_scanned_at !== null,
            ])->all());

        return ['rounds' => $rounds, 'scans' => $scans];
    }

    /**
     * @param  list<string>  $missing
     * @return array{schedule: string, start: string, end: string, status: string, status_label: string, expected: int, done: int, missing: list<string>}
     */
    private static function row(string $schedule, CarbonImmutable $start, CarbonImmutable $end, ?RoundStatus $status, int $expected, int $done, array $missing): array
    {
        return [
            'schedule' => $schedule,
            'start' => $start->utc()->toIso8601String(),
            'end' => $end->utc()->toIso8601String(),
            'status' => $status === null ? 'upcoming' : $status->value,
            'status_label' => $status === null ? (string) __('Por hacer') : $status->label(),
            'expected' => $expected,
            'done' => $done,
            'missing' => $missing,
        ];
    }
}
