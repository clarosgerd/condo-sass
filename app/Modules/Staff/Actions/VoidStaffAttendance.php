<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffAttendance;
use Illuminate\Validation\ValidationException;

/**
 * PE3 (PER-07): anula una marca equivocada, con motivo. No se borra: queda en la lista tachada.
 */
final class VoidStaffAttendance
{
    public function handle(StaffAttendance $attendance, ?int $userId, string $reason): StaffAttendance
    {
        if ($attendance->voided_at !== null) {
            throw ValidationException::withMessages(['reason' => __('Esa marca ya estaba anulada.')]);
        }

        $attendance->forceFill(['voided_at' => now(), 'voided_by' => $userId, 'void_reason' => trim($reason)])->save();

        return $attendance;
    }
}
