<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

use App\Modules\Staff\Enums\AttendanceKind;
use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Models\StaffReplacement;
use App\Modules\Staff\Models\StaffShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * @internal PE3 (PER-07): la asistencia de un día en el condominio activo, turno por turno.
 *
 * - Cada turno del día lo cumple la persona asignada o, si falta, quien la cubre. Si falta y nadie la
 *   cubre, el turno queda justificado con el motivo de la ausencia.
 * - La entrada es la primera marca de entrada entre ENTRY_BEFORE minutos antes del inicio y el fin; la
 *   salida, la última de salida desde la entrada hasta EXIT_AFTER minutos después del fin. Así un turno
 *   nocturno toma la salida de la mañana siguiente.
 * - Estado: present, late (entró pasada la tolerancia), absent (pasó la tolerancia sin entrada),
 *   pending (todavía no empezó o está dentro de la tolerancia) o excused. `early` dice si salió antes.
 * - Las horas son de pared en Bolivia; las marcas anuladas no cuentan.
 */
final class AttendanceDay
{
    public const int ENTRY_BEFORE = 120;

    public const int EXIT_AFTER = 360;

    /**
     * @return array{rows: list<array<string, mixed>>, marks: list<array<string, mixed>>}
     */
    public static function build(CarbonImmutable $day): array
    {
        $date = $day->toDateString();
        $midnight = CarbonImmutable::parse($date, StaffCalendar::TIMEZONE);
        $assignments = StaffAssignment::query()->with('member')->where('starts_on', '<=', $date)->openOn($day)->get();
        $shifts = StaffShift::query()->whereIn('staff_assignment_id', $assignments->modelKeys())->orderBy('starts_at')->get()->groupBy('staff_assignment_id');
        $absences = StaffAbsence::query()->whereIn('staff_member_id', $assignments->pluck('staff_member_id')->unique()->all())
            ->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->get()->keyBy('staff_member_id');
        $replacements = StaffReplacement::query()->with('replacement')->whereIn('staff_absence_id', $absences->modelKeys())->get()->keyBy('staff_absence_id');
        $marks = StaffAttendance::query()->with('member')
            ->where('marked_at', '>=', $midnight->subMinutes(self::ENTRY_BEFORE)->utc())
            ->where('marked_at', '<', $midnight->addMinutes(2 * 1440 + self::EXIT_AFTER)->utc())
            ->orderBy('marked_at')->orderBy('id')->get();
        $valid = $marks->whereNull('voided_at')->groupBy('staff_member_id');
        $now = self::minutes(CarbonImmutable::now(), $midnight);
        $rows = [];

        foreach ($assignments as $assignment) {
            $absence = $absences->get($assignment->staff_member_id);
            $replacement = $absence === null ? null : $replacements->get($absence->id);

            foreach ($shifts->get($assignment->id, collect()) as $shift) {
                if (! in_array($day->isoWeekday(), $shift->days, true)) {
                    continue;
                }

                $memberId = $replacement->replacement_id ?? $assignment->staff_member_id;
                $row = [
                    'key' => $shift->id.'-'.$date,
                    'member_id' => $memberId,
                    'name' => $replacement === null ? $assignment->member->name : $replacement->replacement->name,
                    'position_label' => $assignment->position->label(),
                    'starts_at' => $shift->start(),
                    'ends_at' => $shift->end(),
                    'overnight' => $shift->overnight(),
                    'tolerance_minutes' => $shift->tolerance_minutes,
                    'covering' => $replacement === null ? null : $assignment->member->name,
                    'absence' => $absence?->kind->label(),
                ];

                $rows[] = $absence !== null && $replacement === null
                    ? [...$row, 'status' => 'excused', 'early' => false, 'entry' => null, 'exit' => null, 'late_minutes' => 0, 'worked_minutes' => null]
                    : [...$row, ...self::compare($shift, $valid->get($memberId, collect()), $midnight, $now)];
            }
        }

        usort($rows, fn (array $one, array $other): int => [$one['starts_at'], $one['name']] <=> [$other['starts_at'], $other['name']]);

        $end = $midnight->addDay();

        return [
            'rows' => $rows,
            'marks' => array_values($marks->filter(fn (StaffAttendance $mark): bool => $mark->marked_at->greaterThanOrEqualTo($midnight) && $mark->marked_at->lessThan($end))
                ->map(fn (StaffAttendance $mark): array => [
                    'id' => $mark->id,
                    'member_id' => $mark->staff_member_id,
                    'name' => $mark->member->name,
                    'kind' => $mark->kind->value,
                    'kind_label' => $mark->kind->label(),
                    'marked_at' => $mark->marked_at->toIso8601String(),
                    'method_label' => $mark->method->label(),
                    'reason' => $mark->reason,
                    'voided' => $mark->voided_at !== null,
                    'void_reason' => $mark->void_reason,
                ])->all()),
        ];
    }

    /**
     * @param  Collection<int, StaffAttendance>  $marks
     * @return array{status: string, early: bool, entry: string|null, exit: string|null, late_minutes: int, worked_minutes: int|null}
     */
    private static function compare(StaffShift $shift, Collection $marks, CarbonImmutable $midnight, int $now): array
    {
        [$start, $end] = $shift->span();
        $entry = $marks->first(function (StaffAttendance $mark) use ($start, $end, $midnight): bool {
            $minutes = self::minutes($mark->marked_at, $midnight);

            return $mark->kind === AttendanceKind::In && $minutes >= $start - self::ENTRY_BEFORE && $minutes < $end;
        });
        $from = $entry === null ? $start : self::minutes($entry->marked_at, $midnight);
        $exit = $marks->last(function (StaffAttendance $mark) use ($from, $end, $midnight): bool {
            $minutes = self::minutes($mark->marked_at, $midnight);

            return $mark->kind === AttendanceKind::Out && $minutes > $from && $minutes <= $end + self::EXIT_AFTER;
        });
        $in = $entry === null ? null : self::minutes($entry->marked_at, $midnight);
        $out = $exit === null ? null : self::minutes($exit->marked_at, $midnight);
        $limit = $start + $shift->tolerance_minutes;

        $status = match (true) {
            $in !== null => $in > $limit ? 'late' : 'present',
            $now <= $limit => 'pending',
            default => 'absent',
        };

        return [
            'status' => $status,
            'early' => $out !== null && $out < $end,
            'entry' => $entry === null ? null : self::clock($entry->marked_at),
            'exit' => $exit === null ? null : self::clock($exit->marked_at),
            'late_minutes' => $in !== null && $in > $start ? $in - $start : 0,
            'worked_minutes' => $in !== null && $out !== null ? $out - $in : null,
        ];
    }

    /** Minutos desde la medianoche del día (negativos antes, más de 1440 al otro día). */
    private static function minutes(\DateTimeInterface $instant, CarbonImmutable $midnight): int
    {
        return (int) floor((CarbonImmutable::instance($instant)->getTimestamp() - $midnight->getTimestamp()) / 60);
    }

    private static function clock(\DateTimeInterface $instant): string
    {
        return CarbonImmutable::instance($instant)->setTimezone(StaffCalendar::TIMEZONE)->format('H:i');
    }
}
