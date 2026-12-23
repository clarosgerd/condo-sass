<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffAbsenceKind;
use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Support\ReplacementConflicts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PE2 (PER-04): carga un permiso, vacaciones o baja. Vale en todos los condominios de la persona. Dos
 * ausencias de la misma persona no se pisan, y quien la está reemplazando en esos días no puede faltar
 * sin que antes se cambie el reemplazo.
 */
final class SaveStaffAbsence
{
    /**
     * @param  array{kind: StaffAbsenceKind, starts_on: CarbonImmutable, ends_on: CarbonImmutable, notes: ?string}  $data
     */
    public function handle(StaffMember $member, array $data, ?int $createdBy = null): StaffAbsence
    {
        if (! $member->is_active) {
            throw ValidationException::withMessages(['starts_on' => __('La persona está desactivada.')]);
        }

        $starts = $data['starts_on']->toDateString();
        $ends = $data['ends_on']->toDateString();

        return DB::transaction(function () use ($member, $data, $starts, $ends, $createdBy): StaffAbsence {
            StaffMember::query()->whereKey($member->id)->lockForUpdate()->first();

            if (StaffAbsence::query()->where('staff_member_id', $member->id)->where('starts_on', '<=', $ends)->where('ends_on', '>=', $starts)->exists()) {
                throw ValidationException::withMessages(['starts_on' => __('Ya tiene una ausencia cargada en esas fechas.')]);
            }

            if (ReplacementConflicts::covering($member->id, $starts, $ends)) {
                throw ValidationException::withMessages(['starts_on' => __('En esas fechas está reemplazando a otra persona: cambiá ese reemplazo primero.')]);
            }

            $absence = new StaffAbsence([...$data, 'starts_on' => $starts, 'ends_on' => $ends]);
            $absence->forceFill(['staff_member_id' => $member->id, 'organization_id' => $member->organization_id, 'created_by' => $createdBy])->save();

            return $absence;
        });
    }
}
