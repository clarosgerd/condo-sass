<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * X1: el superadmin dice quién responde por cada administradora.
 */
final class OrganizationManagerController extends Controller
{
    public function store(Request $request, Organization $organization, AddOrganizationManager $add): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']], attributes: ['email' => __('correo')]);
        $add->handle($organization, $data['email']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Responsable agregado: ya ve el plan de la administradora.')]);

        return to_route('platform.organizations.edit', $organization);
    }

    public function destroy(Organization $organization, OrganizationManager $manager): RedirectResponse
    {
        $manager->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ya no es responsable de la administradora.')]);

        return to_route('platform.organizations.edit', $organization);
    }
}
