<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Staff\Actions\AddStaffDocument;
use App\Modules\Staff\Actions\DeleteStaffDocument;
use App\Modules\Staff\Http\Requests\StaffDocumentRequest;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Support\StaffFiles;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** PE1 (PER-01): los documentos de una ficha del personal. */
final class StaffDocumentController extends Controller
{
    public function store(StaffDocumentRequest $request, Organization $organization, StaffMember $staffMember, AddStaffDocument $add, #[CurrentUser] User $user): RedirectResponse
    {
        abort_unless($staffMember->organization_id === $organization->id, 404);
        $add->handle($staffMember, $request->documentData(), $request->upload(), $user->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Documento agregado.')]);

        return to_route('organization.staff.show', [$organization->id, $staffMember->id]);
    }

    public function download(Organization $organization, StaffMember $staffMember, StaffDocument $staffDocument): StreamedResponse
    {
        $this->ensureOwned($organization, $staffMember, $staffDocument);

        return StaffFiles::download($staffDocument->file_path, $staffDocument->file_name);
    }

    public function destroy(Organization $organization, StaffMember $staffMember, StaffDocument $staffDocument, DeleteStaffDocument $delete): RedirectResponse
    {
        $this->ensureOwned($organization, $staffMember, $staffDocument);
        $delete->handle($staffDocument);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Documento quitado.')]);

        return to_route('organization.staff.show', [$organization->id, $staffMember->id]);
    }

    private function ensureOwned(Organization $organization, StaffMember $member, StaffDocument $document): void
    {
        abort_unless($member->organization_id === $organization->id && $document->staff_member_id === $member->id, 404);
    }
}
