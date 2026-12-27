<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MeetingAttendance;
use App\Modules\Community\Support\MeetingRoster;
use Illuminate\Validation\ValidationException;

/**
 * MT1 (COM-04): la administración marca presente una vivienda (asamblea) o una persona (informativa):
 * los que fueron en persona, o los representados con poder (proxy: a nombre de quién). Si ya estaba,
 * actualiza el poder.
 */
final class MarkAttendance
{
    public function __construct(private readonly MeetingRoster $roster) {}

    public function handle(Meeting $meeting, ?int $unitId, ?int $userId, ?string $proxy, int $markedBy): MeetingAttendance
    {
        if ($meeting->status !== MeetingStatus::Called) {
            throw ValidationException::withMessages(['meeting' => __('La asistencia se marca en una reunión convocada, antes del acta.')]);
        }

        if ($meeting->audience->byUnit()) {
            if ($unitId === null || ! in_array($unitId, array_column($this->roster->unitsForRoster(), 'id'), true)) {
                throw ValidationException::withMessages(['unit_id' => __('Esa vivienda no está convocada.')]);
            }
            $who = ['unit_id' => $unitId];
        } else {
            if ($userId === null || ! $this->roster->isResident($userId)) {
                throw ValidationException::withMessages(['user_id' => __('Esa persona no está convocada.')]);
            }
            $who = ['user_id' => $userId];
        }

        $proxy = trim((string) $proxy) ?: null;
        $attendance = MeetingAttendance::query()->firstOrNew(['meeting_id' => $meeting->id, ...$who]);

        if (! $attendance->exists) {
            $attendance->fill(['source' => MeetingAttendance::MANUAL, 'marked_by' => $markedBy]);
        }

        $attendance->proxy = $proxy;
        $attendance->save();

        return $attendance;
    }
}
