<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffReplacement;
use App\Modules\Staff\Models\StaffShift;
use Carbon\CarbonImmutable;

/**
 * @internal PE2 (PER-03): la grilla de una semana del condominio activo. Cada día lleva los turnos de
 * las asignaciones vigentes ese día; si la persona falta, dice por qué y quién la cubre.
 */
final class StaffWeek
{
    /**
     * @return list<array{date: string, slots: list<array{key: string, name: string, position_label: string, starts_at: string, ends_at: string, overnight: bool, tolerance_minutes: int, absence: string|null, replacement: string|null}>}>
     */
    public static function build(CarbonImmutable $monday): array
    {
        $sunday = $monday->addDays(6)->toDateString();
        $assignments = StaffAssignment::query()->with('member')
            ->where('starts_on', '<=', $sunday)->openOn($monday)->get();
        $shifts = StaffShift::query()->whereIn('staff_assignment_id', $assignments->modelKeys())
            ->orderBy('starts_at')->get()->groupBy('staff_assignment_id');
        $absences = StaffAbsence::query()->whereIn('staff_member_id', $assignments->pluck('staff_member_id')->unique()->all())
            ->where('starts_on', '<=', $sunday)->where('ends_on', '>=', $monday->toDateString())->get();
        $replacements = StaffReplacement::query()->with('replacement')->whereIn('staff_absence_id', $absences->modelKeys())
            ->get()->keyBy('staff_absence_id');
        $days = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $day = $monday->addDays($offset);
            $date = $day->toDateString();
            $slots = [];

            foreach ($assignments as $assignment) {
                if ($assignment->starts_on->toDateString() > $date || ($assignment->ends_on !== null && $assignment->ends_on->toDateString() < $date)) {
                    continue;
                }

                $absence = $absences->first(fn (StaffAbsence $absence): bool => $absence->staff_member_id === $assignment->staff_member_id && $absence->covers($date));

                foreach ($shifts->get($assignment->id, collect()) as $shift) {
                    if (! in_array($day->isoWeekday(), $shift->days, true)) {
                        continue;
                    }

                    $slots[] = [
                        'key' => $shift->id.'-'.$date,
                        'name' => $assignment->member->name,
                        'position_label' => $assignment->position->label(),
                        'starts_at' => $shift->start(),
                        'ends_at' => $shift->end(),
                        'overnight' => $shift->overnight(),
                        'tolerance_minutes' => $shift->tolerance_minutes,
                        'absence' => $absence?->kind->label(),
                        'replacement' => $absence === null ? null : $replacements->get($absence->id)?->replacement->name,
                    ];
                }
            }

            usort($slots, fn (array $one, array $other): int => [$one['starts_at'], $one['name']] <=> [$other['starts_at'], $other['name']]);
            $days[] = ['date' => $date, 'slots' => $slots];
        }

        return $days;
    }
}
