<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Actions\CreateCondominium;
use App\Modules\Tenancy\Actions\UpdateCondominium;
use App\Modules\Tenancy\Http\Controllers\CondominiumOptions;
use App\Modules\Tenancy\Http\Requests\CondominiumRequest;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C2: alta y edición de condominios desde la plataforma (superadmin). La autorización va en cada
 * ruta (`can:`).
 */
final class CondominiumController extends Controller
{
    public function create(Organization $organization): Response
    {
        return Inertia::render('platform/condominiums/create', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'country' => $organization->country],
            'options' => CondominiumOptions::all(),
        ]);
    }

    public function store(CondominiumRequest $request, Organization $organization, CreateCondominium $create): RedirectResponse
    {
        $adminEmail = $request->validated('admin_email');
        $admin = is_string($adminEmail) && $adminEmail !== ''
            ? User::query()->where('email', $adminEmail)->firstOrFail()
            : null;

        $create->handle($organization, $request->condominiumData(), $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Condominio creado.')]);

        return to_route('platform.organizations.edit', $organization);
    }

    public function edit(Condominium $condominium): Response
    {
        return Inertia::render('platform/condominiums/edit', [
            'organization' => ['id' => $condominium->organization->id, 'name' => $condominium->organization->name],
            'condominium' => CondominiumOptions::present($condominium),
            'options' => CondominiumOptions::all(),
        ]);
    }

    public function update(CondominiumRequest $request, Condominium $condominium, UpdateCondominium $update): RedirectResponse
    {
        $update->handle($condominium, $request->condominiumData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Condominio actualizado.')]);

        return to_route('platform.condominiums.edit', $condominium);
    }
}
