<?php

namespace App\Http\Middleware;

use App\Modules\Tenancy\Authorization\TenantAuthorization;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Support\PlanFeatures;
use App\Shared\Navigation\Navigation;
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
            // D1: menú según lo que el usuario puede abrir (ver App\Shared\Navigation\Navigation).
            'navigation' => fn () => $request->user() === null ? [] : app(Navigation::class)->for($request->user()),
            // B4: condominios a los que puede cambiar (selector del menú).
            'condominiums' => fn () => $this->condominiums($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Condominio activo y permisos del usuario en él, para el menú. Nulo fuera de un condominio.
     *
     * @return array{id: int, name: string, unitLabel: string, unitLabelPlural: string, timezone: string, currency: string, isDemo: bool, features: list<string>, permissions: list<string>}|null
     */
    private function tenant(Request $request): ?array
    {
        $condominiumId = app(TenantContext::class)->id();
        $user = $request->user();

        if ($condominiumId === null || $user === null) {
            return null;
        }

        $condominium = Condominium::query()->with('organization.plan')->findOrFail($condominiumId);

        return [
            'id' => $condominium->id,
            'name' => $condominium->name,
            'unitLabel' => $condominium->unit_label,
            'unitLabelPlural' => $condominium->unitLabelPlural(),
            // D2: las fechas se muestran en la zona del condominio.
            'timezone' => $condominium->timezone,
            // E3: los montos se muestran en la moneda del condominio.
            'currency' => $condominium->currency,
            // SP3: la administradora Demo se reinicia todos los días (aviso fijo, LP2).
            'isDemo' => (bool) $condominium->organization->plan?->is_demo,
            // SP4: las funciones del plan (p. ej. `utilities`), para no ofrecer lo que no tiene.
            'features' => PlanFeatures::ofCondominium($condominium->id),
            'permissions' => app(TenantAuthorization::class)->permissionsOf($user),
        ];
    }

    /**
     * @return list<array{id: int, name: string, organization: string}>
     */
    private function condominiums(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        /** @var list<array{id: int, name: string, organization: string}> */
        return Membership::query()->usable()
            ->where('memberships.user_id', $user->getKey())
            ->with('condominium.organization')
            ->get()
            ->map(fn (Membership $membership) => [
                'id' => $membership->condominium->id,
                'name' => $membership->condominium->name,
                'organization' => $membership->condominium->organization->name,
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }
}
