<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Actions\DeleteStaffAssignment;
use App\Modules\Staff\Actions\SaveStaffAssignment;
use App\Modules\Staff\Http\Requests\StaffAssignmentRequest;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * PE1 (PER-02): las asignaciones de una persona a los condominios. La asignación llega como número y
 * se busca en toda la administradora: es de un condominio y el activo de quien edita puede ser otro.
 */
final class StaffAssignmentController extends Controller
{
    public function store(StaffAssignmentRequest $request, Organization $organization, StaffMember $staffMember, SaveStaffAssignment $save): RedirectResponse
    {
        abort_unless($staffMember->organization_id === $organization->id, 404);
        $save->handle($staffMember, null, $request->assignmentData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Asignación guardada.')]);

        return to_route('organization.staff.show', [$organization->id, $staffMember->id]);
    }

    public function update(StaffAssignmentRequest $request, Organization $organization, StaffMember $staffMember, int $assignment, SaveStaffAssignment $save): RedirectResponse
    {
        $save->handle($staffMember, $this->assignment($organization, $staffMember, $assignment), $request->assignmentData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Asignación guardada.')]);

        return to_route('organization.staff.show', [$organization->id, $staffMember->id]);
    }

    public function destroy(Organization $organization, StaffMember $staffMember, int $assignment, DeleteStaffAssignment $delete): RedirectResponse
    {
        $delete->handle($this->assignment($organization, $staffMember, $assignment));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Asignación borrada.')]);

        return to_route('organization.staff.show', [$organization->id, $staffMember->id]);
    }

    private function assignment(Organization $organization, StaffMember $member, int $id): StaffAssignment
    {
        abort_unless($member->organization_id === $organization->id, 404);

        return StaffAssignment::forOrganization($organization->id)->where('staff_member_id', $member->id)->findOrFail($id);
    }
}
