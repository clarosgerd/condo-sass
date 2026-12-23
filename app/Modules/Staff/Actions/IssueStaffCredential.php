<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Support\StaffTokens;

/**
 * PE3 (PER-05): da o renueva la credencial con QR de una persona del personal. Al renovarla, la
 * anterior deja de servir (por ejemplo, si se perdió).
 */
final class IssueStaffCredential
{
    public function handle(StaffMember $member): StaffMember
    {
        $token = StaffTokens::generate();

        $member->forceFill([
            'credential_token' => $token,
            'credential_hash' => StaffTokens::hash($token),
            'credential_issued_at' => now(),
        ])->save();

        return $member;
    }
}
