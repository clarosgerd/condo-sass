<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MeetingAttendance;
use Illuminate\Validation\ValidationException;

/**
 * MT1 (COM-04): la administración saca una asistencia (tocó «Unirme» pero no estuvo, o se marcó por
 * error). Solo antes del acta.
 */
final class UnmarkAttendance
{
    public function handle(Meeting $meeting, MeetingAttendance $attendance): void
    {
        if ($meeting->status !== MeetingStatus::Called || $attendance->meeting_id !== $meeting->id) {
            throw ValidationException::withMessages(['meeting' => __('La asistencia se corrige en una reunión convocada, antes del acta.')]);
        }

        $attendance->delete();
    }
}
