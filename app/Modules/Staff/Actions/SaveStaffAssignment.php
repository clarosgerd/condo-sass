<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffPosition;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Tenancy\Actions\ListOrganizationCondominiums;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PE1 (PER-02): asigna a una persona a un condominio de su administradora, o cambia una asignación.
 * El condominio no cambia: para otro, otra asignación. En el mismo condominio no puede tener dos que
 * se pisen en fechas.
 */
final class SaveStaffAssignment
{
    public function __construct(
        private readonly ListOrganizationCondominiums $condominiums,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array{condominium_id?: int, position: StaffPosition, starts_on: CarbonImmutable, ends_on: ?CarbonImmutable, notes: ?string}  $data
     */
    public function handle(StaffMember $member, ?StaffAssignment $assignment, array $data): StaffAssignment
    {
        if ($assignment === null && ! $member->is_active) {
            throw ValidationException::withMessages(['condominium_id' => __('La persona está desactivada: activala para asignarla.')]);
        }

        $condominiumId = $assignment->condominium_id ?? (int) ($data['condominium_id'] ?? 0);
        $owned = array_column($this->condominiums->handle($member->organization_id), 'id');

        if (! in_array($condominiumId, $owned, true)) {
            throw ValidationException::withMessages(['condominium_id' => __('Elegí un condominio de la administradora.')]);
        }

        return $this->tenant->run($condominiumId, fn (): StaffAssignment => DB::transaction(function () use ($member, $assignment, $data): StaffAssignment {
            // Las asignaciones de la persona en el condominio, en orden: así dos guardados a la vez no se pisan.
            $others = StaffAssignment::query()->where('staff_member_id', $member->id)
                ->when($assignment !== null, fn ($query) => $query->whereKeyNot($assignment->id))
                ->orderBy('id')->lockForUpdate()->get();
            $starts = $data['starts_on']->toDateString();
            $ends = $data['ends_on']?->toDateString();

            foreach ($others as $other) {
                $otherEnds = $other->ends_on?->toDateString();

                if (($ends === null || $other->starts_on->toDateString() <= $ends) && ($otherEnds === null || $starts <= $otherEnds)) {
                    throw ValidationException::withMessages(['starts_on' => __('Ya tiene una asignación en este condominio en esas fechas.')]);
                }
            }

            $assignment ??= new StaffAssignment;
            $assignment->fill([
                'position' => $data['position'],
                'starts_on' => $starts,
                'ends_on' => $ends,
                'notes' => $data['notes'],
            ]);
            $assignment->forceFill(['staff_member_id' => $member->id, 'organization_id' => $member->organization_id])->save();

            return $assignment;
        }));
    }
}
