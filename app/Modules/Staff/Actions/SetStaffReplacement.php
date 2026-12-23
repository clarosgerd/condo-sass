<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffReplacement;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PE2 (PER-04): quién cubre a una persona ausente en el condominio activo, o nadie (null). Tiene que
 * ser otra persona activa del personal de la administradora, que no falte esos días ni esté cubriendo
 * a otra en el mismo condominio.
 */
final class SetStaffReplacement
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(StaffAbsence $absence, ?int $replacementId, ?string $notes = null): ?StaffReplacement
    {
        $condominiumId = $this->tenant->idOrFail();

        if (! StaffAssignment::query()->where('staff_member_id', $absence->staff_member_id)->exists()) {
            throw ValidationException::withMessages(['replacement_id' => __('La persona no trabaja en este condominio.')]);
        }

        return DB::transaction(function () use ($absence, $replacementId, $notes, $condominiumId): ?StaffReplacement {
            $current = StaffReplacement::query()->where('staff_absence_id', $absence->id)->lockForUpdate()->first();

            if ($replacementId === null) {
                $current?->delete();

                return null;
            }

            $replacement = StaffMember::query()->where('organization_id', $absence->organization_id)->where('is_active', true)->find($replacementId);
            $starts = $absence->starts_on->toDateString();
            $ends = $absence->ends_on->toDateString();

            if ($replacement === null || $replacement->id === $absence->staff_member_id) {
                throw ValidationException::withMessages(['replacement_id' => __('Elegí a otra persona activa del personal.')]);
            }

            if (StaffAbsence::query()->where('staff_member_id', $replacement->id)->where('starts_on', '<=', $ends)->where('ends_on', '>=', $starts)->exists()) {
                throw ValidationException::withMessages(['replacement_id' => __(':name también falta en esas fechas.', ['name' => $replacement->name])]);
            }

            $busy = StaffReplacement::query()->where('replacement_id', $replacement->id)
                ->when($current !== null, fn ($query) => $query->whereKeyNot($current->id))
                ->whereHas('absence', fn ($query) => $query->where('starts_on', '<=', $ends)->where('ends_on', '>=', $starts))
                ->exists();

            if ($busy) {
                throw ValidationException::withMessages(['replacement_id' => __(':name ya está cubriendo a otra persona acá en esas fechas.', ['name' => $replacement->name])]);
            }

            $current ??= (new StaffReplacement)->forceFill(['staff_absence_id' => $absence->id, 'organization_id' => $absence->organization_id, 'condominium_id' => $condominiumId]);
            $current->forceFill(['replacement_id' => $replacement->id, 'notes' => $notes])->save();

            return $current;
        });
    }
}
