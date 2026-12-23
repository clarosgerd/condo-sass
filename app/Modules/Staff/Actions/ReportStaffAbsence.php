<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffAbsenceKind;
use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PE2 (PER-04): la administración del condominio carga la ausencia de alguien que trabaja ahí y, si
 * ya lo sabe, quién la cubre en el condominio. Todo o nada.
 */
final class ReportStaffAbsence
{
    public function __construct(private readonly SaveStaffAbsence $absences, private readonly SetStaffReplacement $replacements) {}

    /**
     * @param  array{kind: StaffAbsenceKind, starts_on: CarbonImmutable, ends_on: CarbonImmutable, notes: ?string}  $data
     */
    public function handle(StaffMember $member, array $data, ?int $replacementId, ?int $createdBy = null): StaffAbsence
    {
        return DB::transaction(function () use ($member, $data, $replacementId, $createdBy): StaffAbsence {
            $absence = $this->absences->handle($member, $data, $createdBy);

            if ($replacementId !== null) {
                $this->replacements->handle($absence, $replacementId);
            }

            return $absence;
        });
    }
}
