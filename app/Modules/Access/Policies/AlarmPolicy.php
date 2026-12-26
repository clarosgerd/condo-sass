<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Models\User;
use App\Modules\Access\Models\Alarm;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * AL1 (ACC-18): los residentes activan la alarma (alarms.raise); portería y la administración la
 * atienden (alarms.respond). El directorio ve el historial, como la bitácora (access.view).
 */
final class AlarmPolicy extends TenantPolicy
{
    /** El panel de alarmas y su historial. */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::AlarmsRespond) || $this->allows($user, Permission::AccessView);
    }

    /** Activar una y ver las propias. */
    public function raise(User $user): bool
    {
        return $this->allows($user, Permission::AlarmsRaise);
    }

    /** Tomarla y cerrarla. */
    public function respond(User $user, ?Alarm $alarm = null): bool
    {
        return $this->allows($user, Permission::AlarmsRespond, $alarm);
    }

    /** Solo quien la activó avisa que fue sin querer. */
    public function cancel(User $user, Alarm $alarm): bool
    {
        return $alarm->user_id === $user->id && $this->allows($user, Permission::AlarmsRaise, $alarm);
    }
}
