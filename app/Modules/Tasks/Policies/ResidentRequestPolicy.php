<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Policies;

use App\Models\User;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;
use Illuminate\Support\Facades\Gate;

/**
 * T1 y T2: los residentes y el guardia envían solicitudes y ven las suyas. La administración las ve
 * todas y las resuelve (ella crea tareas directamente); el directorio las mira. Quien tiene la tarea
 * ve las solicitudes unidas a ella, sin saber quién las envió.
 */
final class ResidentRequestPolicy extends TenantPolicy
{
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::TasksRequest) && ! $this->allows($user, Permission::TasksManage);
    }

    /** La bandeja de la administración, con las de todos. */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::TasksView);
    }

    /** Como propia, en la pantalla de quien la envió. */
    public function viewOwn(User $user, ResidentRequest $request): bool
    {
        return $request->user_id === $user->id;
    }

    /** Sus archivos. */
    public function view(User $user, ResidentRequest $request): bool
    {
        return $this->viewOwn($user, $request) || $this->allows($user, Permission::TasksView, $request)
            || ($request->task !== null && Gate::forUser($user)->allows('view', $request->task));
    }

    /** Hasta que la administración la resuelve. */
    public function attach(User $user, ResidentRequest $request): bool
    {
        return $this->viewOwn($user, $request) && $request->isPending();
    }

    public function resolve(User $user, ResidentRequest $request): bool
    {
        return $this->allows($user, Permission::TasksManage, $request);
    }
}
