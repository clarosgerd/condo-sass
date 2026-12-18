<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Api;

use App\Http\Api\ApiException;
use App\Modules\Billing\Support\ResidentPortal;
use Illuminate\Http\Request;

/**
 * @internal I1: el filtro `unit_id` de los listados del residente. Sin él, todas sus unidades; con
 * una que no es suya, 403 (no se dice si existe).
 */
final class UnitFilter
{
    /**
     * @return list<int>
     */
    public static function resolve(Request $request, ResidentPortal $portal): array
    {
        $mine = $portal->unitIds((int) $request->user()?->getAuthIdentifier());
        $unit = $request->query('unit_id');

        if ($unit === null || $unit === '') {
            return $mine;
        }

        if (! is_numeric($unit) || ! in_array((int) $unit, $mine, true)) {
            throw new ApiException(403, 'forbidden', __('Esa unidad no es tuya.'));
        }

        return [(int) $unit];
    }

    public static function limit(Request $request): int
    {
        return max(1, min(100, (int) $request->query('limit', '20')));
    }
}
