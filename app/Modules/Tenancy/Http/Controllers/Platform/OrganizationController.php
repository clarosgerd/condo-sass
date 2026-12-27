<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\ActivateOrganization;
use App\Modules\Tenancy\Actions\CreateOrganization;
use App\Modules\Tenancy\Actions\SuspendOrganization;
use App\Modules\Tenancy\Actions\UpdateOrganization;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Http\Requests\OrganizationRequest;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Support\OrganizationUsage;
use App\Modules\Tenancy\Support\UsageRate;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C1: administradoras, solo superadmin. La autorización va en cada ruta (`can:`).
 */
final class OrganizationController extends Controller
{
    public function index(Request $request): Response
    {
        $listing = Listing::fromRequest($request, [
            'name' => 'name',
            'country' => 'country',
            'condominiums' => 'condominiums_count',
            'units' => 'units_count',
            'residents' => 'residents_count',
            'users' => 'users_count',
            'status' => 'status',
        ], defaultSort: 'name');

        // D8: contadores de uso por administradora.
        $query = Organization::query()
            ->select('organizations.*')
            ->with('plan')
            ->withCount('condominiums')
            ->selectSub(OrganizationUsage::unitsSubquery(), 'units_count')
            ->selectSub(OrganizationUsage::residentsSubquery(), 'residents_count')
            ->selectSub(OrganizationUsage::usersSubquery(), 'users_count');
        $listing->search($query, ['name', 'contact_email']);
        $listing->sort($query)->orderBy('id');

        $organizations = $listing->paginate($query)
            ->through(fn (Organization $organization) => [
                ...$this->present($organization),
                'condominiums_count' => $organization->condominiums_count,
                ...self::usage($organization, (int) $organization->getAttribute('units_count')),
                'residents_count' => (int) $organization->getAttribute('residents_count'),
                'users_count' => (int) $organization->getAttribute('users_count'),
            ]);

        return Inertia::render('platform/organizations/index', [
            'organizations' => $organizations,
            'filters' => $listing->filters(),
            'totals' => $this->totals(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('platform/organizations/create', ['plans' => $this->planOptions(null)]);
    }

    public function store(OrganizationRequest $request, CreateOrganization $create): RedirectResponse
    {
        $organization = $create->handle($request->organizationData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Administradora creada.')]);

        return to_route('platform.organizations.edit', $organization);
    }

    public function edit(Organization $organization): Response
    {
        $organization->load(['plan', 'nextPlan']);

        return Inertia::render('platform/organizations/edit', [
            'organization' => $this->present($organization),
            // X6: el cambio de plan que pidió; si se cambia el plan acá, rige ya y lo reemplaza.
            'next_plan' => $organization->nextPlan === null ? null : ['name' => $organization->nextPlan->name, 'from' => $organization->next_plan_from?->toDateString()],
            'plans' => $this->planOptions($organization->plan_id),
            'usage' => self::usage($organization, OrganizationUsage::billableUnits($organization->id)),
            // X1.
            'managers' => $organization->managers()->with('user:id,name,email')->orderBy('id')->get()
                ->map(fn (OrganizationManager $manager) => ['id' => $manager->id, 'name' => $manager->user->name, 'email' => $manager->user->email]),
            'condominiums' => $organization->condominiums()->orderBy('name')->get()
                ->map(fn (Condominium $condominium) => [
                    'id' => $condominium->id,
                    'name' => $condominium->name,
                    'currency' => $condominium->currency,
                    'timezone' => $condominium->timezone,
                ]),
        ]);
    }

    public function update(OrganizationRequest $request, Organization $organization, UpdateOrganization $update): RedirectResponse
    {
        $update->handle($organization, $request->organizationData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Administradora actualizada.')]);

        return to_route('platform.organizations.edit', $organization);
    }

    public function suspend(Organization $organization, SuspendOrganization $suspend): RedirectResponse
    {
        $suspend->handle($organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Administradora suspendida: sus usuarios ya no pueden entrar.')]);

        return back();
    }

    public function activate(Organization $organization, ActivateOrganization $activate): RedirectResponse
    {
        $wasPending = $organization->status === OrganizationStatus::Pending;
        $activate->handle($organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => $wasPending ? __('Alta dada: la administradora ya puede entrar.') : __('Administradora reactivada.')]);

        return back();
    }

    /**
     * @return array{id: int, name: string, country: string, plan_id: int|null, plan: string|null, contact_email: string|null, phone: string|null, tax_id: string|null, status: string, reject_reason: string|null, usage_rate_input: string, plan_usage_rate: string|null}
     */
    private function present(Organization $organization): array
    {
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'country' => $organization->country,
            'plan_id' => $organization->plan_id,
            'plan' => $organization->plan?->name,
            'contact_email' => $organization->contact_email,
            'phone' => $organization->phone,
            'tax_id' => $organization->tax_id,
            'status' => $organization->status->value,
            'reject_reason' => $organization->reject_reason,
            // PL2: el porcentaje propio (vacío = el del plan) y el del plan, para la ayuda del campo.
            'usage_rate_input' => $organization->usage_rate === null ? '' : UsageRate::toInput($organization->usage_rate),
            'plan_usage_rate' => $organization->plan === null ? null : UsageRate::label($organization->plan->usage_rate),
        ];
    }

    /**
     * D8: viviendas facturables frente al tope del plan.
     *
     * @return array{units_count: int, max_units: int|null, exceeds_plan: bool}
     */
    private static function usage(Organization $organization, int $units): array
    {
        return [
            'units_count' => $units,
            'max_units' => $organization->plan?->max_units,
            'exceeds_plan' => $organization->plan?->isExceededBy($units) ?? false,
        ];
    }

    /**
     * Planes para elegir: los activos y, si ya tiene uno inactivo, también ese.
     *
     * @return list<array{id: int, name: string, max_units: int|null, is_active: bool}>
     */
    private function planOptions(?int $currentId): array
    {
        return array_values(Plan::query()
            ->where(fn ($query) => $query->where('is_active', true)->when($currentId !== null, fn ($q) => $q->orWhere('id', $currentId)))
            ->orderByRaw('max_units is null')->orderBy('max_units')->orderBy('name')
            ->get()
            ->map(fn (Plan $plan) => ['id' => $plan->id, 'name' => $plan->name, 'max_units' => $plan->max_units, 'is_active' => $plan->is_active])
            ->all());
    }

    /**
     * D8: totales de la plataforma para el encabezado del panel.
     *
     * @return array{organizations: int, suspended: int, condominiums: int, units: int, residents: int, exceeding: int}
     */
    private function totals(): array
    {
        $rows = Organization::query()->with('plan')->select('organizations.*')
            ->selectSub(OrganizationUsage::unitsSubquery(), 'units_count')
            ->get();

        return [
            'organizations' => $rows->count(),
            'suspended' => $rows->filter(fn (Organization $organization) => ! $organization->isActive())->count(),
            'condominiums' => Condominium::query()->count(),
            'units' => (int) $rows->sum(fn (Organization $organization) => (int) $organization->getAttribute('units_count')),
            'residents' => (int) DB::table('unit_residents')->distinct()->count('user_id'),
            'exceeding' => $rows->filter(fn (Organization $organization) => $organization->plan?->isExceededBy((int) $organization->getAttribute('units_count')) ?? false)->count(),
        ];
    }
}
