<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\CreateAccessPoint;
use App\Modules\Access\Actions\UpdateAccessPoint;
use App\Modules\Access\Http\Requests\AccessPointRequest;
use App\Modules\Access\Models\AccessPoint;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * K1 (ACC-01): puntos de acceso del condominio activo. Son pocos: se listan todos, sin paginar.
 * La autorización va en cada ruta (`can:`).
 */
final class AccessPointController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('condominium/access/points/index', [
            'points' => AccessPoint::query()
                ->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (AccessPoint $point) => [
                    'id' => $point->id,
                    'name' => $point->name,
                    'is_active' => $point->is_active,
                ])->values(),
        ]);
    }

    public function store(AccessPointRequest $request, CreateAccessPoint $create): RedirectResponse
    {
        $point = $create->handle($request->pointData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Punto de acceso :name creado.', ['name' => $point->name])]);

        return to_route('condominium.access.points.index');
    }

    public function update(AccessPointRequest $request, AccessPoint $accessPoint, UpdateAccessPoint $update): RedirectResponse
    {
        $update->handle($accessPoint, $request->pointData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Punto de acceso actualizado.')]);

        return to_route('condominium.access.points.index');
    }
}
