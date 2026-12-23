<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffAbsence;

/** PE2: quita una ausencia cargada; sus reemplazos se van con ella. */
final class DeleteStaffAbsence
{
    public function handle(StaffAbsence $absence): void
    {
        $absence->delete();
    }
}
