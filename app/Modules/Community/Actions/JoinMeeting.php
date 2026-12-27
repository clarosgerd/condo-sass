<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MeetingAttendance;
use App\Modules\Community\Support\MeetingRoster;
use Illuminate\Validation\ValidationException;

/**
 * MT1 (COM-04): «Unirme». Registra la asistencia y devuelve el link de la sala. En una asamblea marca
 * presentes todas las viviendas del propietario; en una informativa, a la persona. A quien no está
 * convocado (la administración que la conduce) lo deja entrar sin registrar nada. Tocarlo de nuevo no
 * duplica.
 */
final class JoinMeeting
{
    public function __construct(private readonly MeetingRoster $roster) {}

    public function handle(Meeting $meeting, int $userId): string
    {
        if (! $meeting->joinable()) {
            throw ValidationException::withMessages(['meeting' => __('Se puede entrar desde media hora antes del inicio hasta una hora después del final.')]);
        }

        if ($meeting->audience->byUnit()) {
            foreach ($this->roster->unitsOf($userId) as $unit) {
                $this->mark($meeting, ['unit_id' => $unit['id']], $userId);
            }
        } elseif ($this->roster->isResident($userId)) {
            $this->mark($meeting, ['user_id' => $userId], $userId);
        }

        return (string) $meeting->link;
    }

    /**
     * @param  array{unit_id: int}|array{user_id: int}  $who
     */
    private function mark(Meeting $meeting, array $who, int $userId): void
    {
        MeetingAttendance::query()->firstOrCreate(
            ['meeting_id' => $meeting->id, ...$who],
            ['source' => MeetingAttendance::JOINED, 'marked_by' => $userId],
        );
    }
}
