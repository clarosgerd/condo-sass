<?php

namespace App\Http\Middleware;

use App\Modules\Tenancy\Authorization\TenantAuthorization;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'isSuperadmin' => (bool) $request->user()?->is_superadmin,
            ],
            // Se resuelve al armar la respuesta, cuando el middleware `condominium` ya fijó el contexto.
            'tenant' => fn () => $this->tenant($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Condominio activo y permisos del usuario en él, para el menú. Nulo fuera de un condominio.
     *
     * @return array{id: int, name: string, permissions: list<string>}|null
     */
    private function tenant(Request $request): ?array
    {
        $condominiumId = app(TenantContext::class)->id();
        $user = $request->user();

        if ($condominiumId === null || $user === null) {
            return null;
        }

        $condominium = Condominium::query()->findOrFail($condominiumId);

        return [
            'id' => $condominium->id,
            'name' => $condominium->name,
            'permissions' => app(TenantAuthorization::class)->permissionsOf($user),
        ];
    }
}
