<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Actions\IssueStaffCredential;
use App\Modules\Staff\Actions\LinkStaffAccount;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Support\StaffQr;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Rules\DemoOnlyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PE3: la credencial con QR de una persona del personal (la escanea portería, PER-05) y la cuenta
 * vinculada con la que marca su propia asistencia (PER-06).
 */
final class StaffCredentialController extends Controller
{
    /** La credencial para imprimir. */
    public function show(Organization $organization, StaffMember $staffMember): Response
    {
        $this->ensureOwned($organization, $staffMember);
        abort_if($staffMember->credential_token === null, 404);

        return Inertia::render('organization/staff/credential', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name],
            'member' => [
                'id' => $staffMember->id,
                'name' => $staffMember->name,
                'document_number' => $staffMember->document_number,
                'position_label' => $staffMember->position->label(),
                'photo_url' => $staffMember->photo_path === null ? null
                    : route('organization.staff.photo', [$organization->id, $staffMember->id, 'v' => $staffMember->updated_at?->getTimestamp()]),
            ],
            'qr' => StaffQr::dataUri((string) $staffMember->credentialContent()),
            'issued_at' => $staffMember->credential_issued_at?->toIso8601String(),
        ]);
    }

    public function store(Organization $organization, StaffMember $staffMember, IssueStaffCredential $issue): RedirectResponse
    {
        $this->ensureOwned($organization, $staffMember);
        $renewed = $staffMember->credential_token !== null;
        $issue->handle($staffMember);
        Inertia::flash('toast', ['type' => 'success', 'message' => $renewed
            ? __('Credencial renovada: la anterior ya no sirve.') : __('Credencial lista para imprimir.')]);

        return back();
    }

    public function account(Request $request, Organization $organization, StaffMember $staffMember, LinkStaffAccount $link): RedirectResponse
    {
        $this->ensureOwned($organization, $staffMember);
        $data = $request->validate(['email' => ['nullable', 'string', 'email', 'max:255', new DemoOnlyEmail($organization->id)]], [], ['email' => __('correo')]);
        $link->handle($staffMember, $data['email'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => $staffMember->user_id === null ? __('Cuenta desvinculada.') : __('Cuenta vinculada.')]);

        return back();
    }

    private function ensureOwned(Organization $organization, StaffMember $member): void
    {
        abort_if($member->organization_id !== $organization->id, 404);
    }
}
