<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

use App\Modules\Staff\Models\StaffReplacement;
use App\Shared\Tenancy\CondominiumScope;

/** @internal PE2: si una persona está cubriendo a otra (en cualquier condominio) en esas fechas. */
final class ReplacementConflicts
{
    public static function covering(int $memberId, string $starts, string $ends): bool
    {
        return StaffReplacement::query()->withoutGlobalScope(CondominiumScope::class)
            ->where('replacement_id', $memberId)
            ->whereHas('absence', fn ($query) => $query->where('starts_on', '<=', $ends)->where('ends_on', '>=', $starts))
            ->exists();
    }
}
