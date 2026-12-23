<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffSiteCode;
use App\Modules\Staff\Support\StaffTokens;
use App\Shared\Tenancy\TenantContext;

/**
 * PE3 (PER-06, D-05): crea o renueva el QR fijo del condominio activo con el que el personal marca su
 * propia asistencia. Al renovarlo, el impreso anterior deja de servir.
 */
final class RenewStaffSiteCode
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(?int $userId): StaffSiteCode
    {
        $this->tenant->idOrFail();
        $token = StaffTokens::generate();
        $code = StaffSiteCode::query()->first() ?? new StaffSiteCode;
        $code->forceFill(['token' => $token, 'token_hash' => StaffTokens::hash($token), 'created_by' => $userId])->save();

        return $code;
    }
}
