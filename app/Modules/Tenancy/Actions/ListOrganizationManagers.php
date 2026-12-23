<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** PE4: quienes responden por una administradora, para avisarles. */
final class ListOrganizationManagers
{
    /** @return Collection<int, User> */
    public function handle(int $organizationId): Collection
    {
        return User::query()
            ->whereIn('id', fn ($query) => $query->select('user_id')->from('organization_managers')->where('organization_id', $organizationId))
            ->orderBy('name')->orderBy('id')->get();
    }
}
