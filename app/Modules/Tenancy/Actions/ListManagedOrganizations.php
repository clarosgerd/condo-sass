<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Builder;

/** PE1: las administradoras por las que responde una persona, por nombre. Casi siempre es una. */
final class ListManagedOrganizations
{
    /** @return list<array{id: int, name: string}> */
    public function handle(int $userId): array
    {
        return array_values(Organization::query()
            ->whereHas('managers', fn (Builder $query) => $query->where('user_id', $userId))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (Organization $organization): array => ['id' => $organization->id, 'name' => $organization->name])
            ->all());
    }
}
