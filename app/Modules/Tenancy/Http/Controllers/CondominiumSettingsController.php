<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\UpdateCondominium;
use App\Modules\Tenancy\Http\Requests\CondominiumRequest;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C2: el administrador edita los ajustes del condominio activo. Siempre el activo: no recibe id.
 */
final class CondominiumSettingsController extends Controller
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function edit(): Response
    {
        $condominium = $this->current();

        return Inertia::render('condominium/settings', [
            'condominium' => CondominiumOptions::present($condominium),
            'options' => CondominiumOptions::all(),
        ]);
    }

    public function update(CondominiumRequest $request, UpdateCondominium $update): RedirectResponse
    {
        $update->handle($this->current(), $request->condominiumData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ajustes guardados.')]);

        return to_route('condominium.settings.edit');
    }

    private function current(): Condominium
    {
        $condominium = Condominium::query()->findOrFail($this->tenant->idOrFail());
        Gate::authorize('update', $condominium);

        return $condominium;
    }
}
