<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Actions\DeleteStaffShift;
use App\Modules\Staff\Actions\SaveStaffShift;
use App\Modules\Staff\Http\Requests\StaffShiftRequest;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffShift;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** PE2 (PER-03): los turnos de una asignación, desde la ficha. Llegan como números (son de un condominio). */
final class StaffShiftController extends Controller
{
    public function store(StaffShiftRequest $request, Organization $organization, StaffMember $staffMember, int $assignment, SaveStaffShift $save): RedirectResponse
    {
        $save->handle($this->assignment($organization, $staffMember, $assignment), null, $request->shiftData());

        return $this->back($organization, $staffMember, __('Turno guardado.'));
    }

    public function update(StaffShiftRequest $request, Organization $organization, StaffMember $staffMember, int $assignment, int $shift, SaveStaffShift $save): RedirectResponse
    {
        $owner = $this->assignment($organization, $staffMember, $assignment);
        $save->handle($owner, $this->shift($owner, $shift), $request->shiftData());

        return $this->back($organization, $staffMember, __('Turno guardado.'));
    }

    public function destroy(Organization $organization, StaffMember $staffMember, int $assignment, int $shift, DeleteStaffShift $delete): RedirectResponse
    {
        $delete->handle($this->shift($this->assignment($organization, $staffMember, $assignment), $shift));

        return $this->back($organization, $staffMember, __('Turno quitado.'));
    }

    private function assignment(Organization $organization, StaffMember $member, int $id): StaffAssignment
    {
        abort_unless($member->organization_id === $organization->id, 404);

        return StaffAssignment::forOrganization($organization->id)->where('staff_member_id', $member->id)->findOrFail($id);
    }

    private function shift(StaffAssignment $assignment, int $id): StaffShift
    {
        return StaffShift::forOrganization($assignment->organization_id)->where('staff_assignment_id', $assignment->id)->findOrFail($id);
    }

    private function back(Organization $organization, StaffMember $member, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('organization.staff.show', [$organization->id, $member->id]);
    }
}
