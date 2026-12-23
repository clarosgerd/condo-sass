<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffReplacement;
use Carbon\CarbonImmutable;

/**
 * @internal PE3: quién trabaja en el condominio activo un día: tiene una asignación abierta o cubre ahí
 * a alguien que falta.
 */
final class StaffWorkplace
{
    /**
     * @return list<int>
     */
    public static function memberIds(CarbonImmutable $day): array
    {
        $date = $day->toDateString();
        $assigned = StaffAssignment::query()->where('starts_on', '<=', $date)->openOn($day)->pluck('staff_member_id');
        $covering = StaffReplacement::query()
            ->whereHas('absence', fn ($query) => $query->where('starts_on', '<=', $date)->where('ends_on', '>=', $date))
            ->pluck('replacement_id');

        return array_values($assigned->merge($covering)->map(fn (mixed $id): int => (int) $id)->unique()->all());
    }

    public static function includes(int $memberId, CarbonImmutable $day): bool
    {
        return in_array($memberId, self::memberIds($day), true);
    }
}
