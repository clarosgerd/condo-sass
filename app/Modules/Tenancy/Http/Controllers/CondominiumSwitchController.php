<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * B4: cambia el condominio activo sin cerrar sesión. La ruta autoriza con
 * CondominiumPolicy::switchTo (membresía con la que puede entrar). Vuelve al inicio: la página
 * anterior puede ser de un registro del otro condominio.
 */
final class CondominiumSwitchController extends Controller
{
    public function __invoke(Request $request, Condominium $condominium): RedirectResponse
    {
        $request->session()->put(ResolveCondominium::SESSION_KEY, $condominium->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ahora estás en :name.', ['name' => $condominium->name])]);

        return to_route('dashboard');
    }
}
