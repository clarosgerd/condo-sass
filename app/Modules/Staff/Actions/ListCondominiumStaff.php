<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;

/**
 * RE5 (PER-10): el personal del condominio activo, para atar un sueldo a una persona: quien tuvo
 * alguna asignación ahí. Con `$activeOnly`, solo las personas activas (más `$keep`, la que ya
 * tenga el gasto). "Rosa Mamani · Limpieza", por nombre.
 */
final class ListCondominiumStaff
{
    /**
     * @return array<int, string>
     */
    public function handle(bool $activeOnly = true, ?int $keep = null): array
    {
        $ids = StaffAssignment::query()->distinct()->pluck('staff_member_id');

        return StaffMember::query()
            ->whereKey($ids)
            ->when($activeOnly, fn ($query) => $query->where(fn ($active) => $active
                ->where('is_active', true)
                ->when($keep !== null, fn ($query) => $query->orWhereKey($keep))))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'position'])
            ->mapWithKeys(fn (StaffMember $member): array => [$member->id => $member->name.' · '.$member->position->label()])
            ->all();
    }
}
