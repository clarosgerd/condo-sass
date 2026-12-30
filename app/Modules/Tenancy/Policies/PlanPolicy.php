<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;

/**
 * D8: los planes los gestiona solo el superadmin (PLT-06).
 */
final class PlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_superadmin;
    }

    public function create(User $user): bool
    {
        return $user->is_superadmin;
    }

    public function update(User $user, Plan $plan): bool
    {
        return $user->is_superadmin;
    }

    /** Solo si ninguna administradora lo usa. */
    public function delete(User $user, Plan $plan): bool
    {
        // SP1: la Demo no se borra; la necesita el reinicio mensual (SP3).
        return $user->is_superadmin && ! $plan->is_demo && ! $plan->organizations()->exists()
            && ! Organization::query()->where('next_plan_id', $plan->id)->exists();
    }
}
