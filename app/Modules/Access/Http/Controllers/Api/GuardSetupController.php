<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

/**
 * M4: lo que la app del guardia necesita para armar el formulario de ingreso, también sin conexión.
 */
#[Group('Portería', weight: 5)]
final class GuardSetupController extends Controller
{
    /**
     * Puntos de acceso activos, viviendas activas (con su residente principal) y tipos de visita.
     * Vienen completos, sin paginar: son los valores que acepta `POST /guard/visits`.
     */
    public function show(ListActiveUnits $units): JsonResponse
    {
        return response()->json(['data' => [
            'access_points' => AccessPoint::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (AccessPoint $point) => ['id' => $point->id, 'name' => $point->name])->values(),
            'units' => $units->handle(),
            'visit_types' => VisitType::options(),
        ]]);
    }
}
