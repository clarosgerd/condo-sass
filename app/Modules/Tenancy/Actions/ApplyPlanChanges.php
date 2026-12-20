<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;

/**
 * X6: los cambios de plan que ya rigen pasan a ser el plan de la administradora. Se puede repetir.
 */
final class ApplyPlanChanges
{
    /**
     * @return list<string> las administradoras que cambiaron
     */
    public function handle(CarbonImmutable $day): array
    {
        $changed = [];

        Organization::query()->whereNotNull('next_plan_id')->whereDate('next_plan_from', '<=', $day->toDateString())
            ->orderBy('id')->get()
            ->each(function (Organization $organization) use (&$changed): void {
                $organization->forceFill([
                    'plan_id' => $organization->next_plan_id,
                    'next_plan_id' => null,
                    'next_plan_from' => null,
                ])->save();
                $changed[] = $organization->name;
            });

        return $changed;
    }
}
