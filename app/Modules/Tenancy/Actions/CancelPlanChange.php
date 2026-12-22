<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Organization;
use Illuminate\Validation\ValidationException;

/**
 * X6: la administradora se arrepiente del cambio de plan antes de que rija.
 */
final class CancelPlanChange
{
    public function handle(Organization $organization): Organization
    {
        if ($organization->next_plan_id === null) {
            throw ValidationException::withMessages(['plan_id' => __('No hay ningún cambio de plan pedido.')]);
        }

        $organization->forceFill(['next_plan_id' => null, 'next_plan_from' => null])->save();

        return $organization;
    }
}
