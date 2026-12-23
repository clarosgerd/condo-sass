<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Staff\Actions\DeleteStaffAbsence;
use App\Modules\Staff\Actions\SaveStaffAbsence;
use App\Modules\Staff\Http\Requests\StaffAbsenceRequest;
use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** PE2 (PER-04): las ausencias de una persona, desde su ficha. */
final class StaffAbsenceController extends Controller
{
    public function store(StaffAbsenceRequest $request, Organization $organization, StaffMember $staffMember, SaveStaffAbsence $save, #[CurrentUser] User $user): RedirectResponse
    {
        abort_unless($staffMember->organization_id === $organization->id, 404);
        $save->handle($staffMember, $request->absenceData(), $user->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ausencia cargada. Cada condominio elige quién la cubre.')]);

        return to_route('organization.staff.show', [$organization->id, $staffMember->id]);
    }

    public function destroy(Organization $organization, StaffMember $staffMember, StaffAbsence $staffAbsence, DeleteStaffAbsence $delete): RedirectResponse
    {
        abort_unless($staffMember->organization_id === $organization->id && $staffAbsence->staff_member_id === $staffMember->id, 404);
        $delete->handle($staffAbsence);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ausencia quitada.')]);

        return to_route('organization.staff.show', [$organization->id, $staffMember->id]);
    }
}
