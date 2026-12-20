<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Actions\CreateCondominium;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Http\Requests\CondominiumRequest;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * X5: quien responde por una administradora activa crea sus condominios. Queda como administrador
 * del nuevo y pasa a ser su condominio activo, para seguir con las viviendas.
 */
final class OrganizationCondominiumController extends Controller
{
    public function create(Organization $organization): Response
    {
        return Inertia::render('organization/condominiums/create', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'country' => $organization->country],
            'options' => CondominiumOptions::all(),
        ]);
    }

    public function store(CondominiumRequest $request, Organization $organization, CreateCondominium $create, #[CurrentUser] User $user): RedirectResponse
    {
        $condominium = $create->handle($organization, $request->condominiumData(), $user);
        $request->session()->put(ResolveCondominium::SESSION_KEY, $condominium->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Condominio creado. Seguí con las viviendas.')]);

        return to_route('organization.guide', $organization->id);
    }
}
