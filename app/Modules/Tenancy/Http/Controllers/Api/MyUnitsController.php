<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Http\Resources\MyUnitResource;
use App\Modules\Tenancy\Models\UnitResident;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * D4: `GET /api/v1/units`, las viviendas del usuario en el condominio de `X-Condominium-Id`.
 * Paginado por cursor (`?cursor=&limit=`, hasta 100).
 */
final class MyUnitsController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $limit = max(1, min(100, (int) $request->query('limit', '20')));

        $residents = UnitResident::query()
            ->with('unit')
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->orderBy('id')
            ->cursorPaginate($limit)
            ->withQueryString();

        return MyUnitResource::collection($residents);
    }
}
