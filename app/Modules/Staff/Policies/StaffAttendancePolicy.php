<?php

declare(strict_types=1);

namespace App\Modules\Staff\Policies;

use App\Models\User;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * PE3: la asistencia del personal.
 *
 * - Portería (quien registra visitas) escanea la credencial y marca entradas y salidas.
 * - La administración del condominio la ve (StaffView) y la corrige (StaffManage).
 * - Quien tiene la cuenta vinculada a una ficha activa marca la suya, sin condominio activo.
 * - PE4: el reporte del período lo ve quien tiene staff.summary (directorio y administración); los
 *   nombres, solo con staff.view.
 */
final class StaffAttendancePolicy extends TenantPolicy
{
    public function gate(User $user): bool
    {
        return $this->allows($user, Permission::AccessRegister);
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::StaffView);
    }

    public function manage(User $user): bool
    {
        return $this->allows($user, Permission::StaffManage);
    }

    public function summary(User $user): bool
    {
        return $this->allows($user, Permission::StaffSummary);
    }

    public function markOwn(User $user): bool
    {
        return StaffMember::query()->where('user_id', $user->id)->where('is_active', true)->exists();
    }
}
