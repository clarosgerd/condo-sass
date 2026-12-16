<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\ActivateOrganization;
use App\Modules\Tenancy\Actions\CreateOrganization;
use App\Modules\Tenancy\Actions\SuspendOrganization;
use App\Modules\Tenancy\Actions\UpdateOrganization;
use App\Modules\Tenancy\Http\Requests\OrganizationRequest;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'status' => 'status',
        ], defaultSort: 'name');

        $query = Organization::query()->withCount('condominiums');
        $listing->search($query, ['name', 'contact_email']);
        $listing->sort($query)->orderBy('id');

        $organizations = $listing->paginate($query)
            ->through(fn (Organization $organization) => [
                ...$this->present($organization),
                'condominiums_count' => $organization->condominiums_count,
            ]);

        return Inertia::render('platform/organizations/index', [
            'organizations' => $organizations,
            'filters' => $listing->filters(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('platform/organizations/create');
    }

    public function store(OrganizationRequest $request, CreateOrganization $create): RedirectResponse
    {
        $organization = $create->handle($request->organizationData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Administradora creada.')]);

        return to_route('platform.organizations.edit', $organization);
    }

    public function edit(Organization $organization): Response
    {
        return Inertia::render('platform/organizations/edit', [
            'organization' => $this->present($organization),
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
        $activate->handle($organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Administradora reactivada.')]);

        return back();
    }

    /**
     * @return array{id: int, name: string, country: string, plan: string|null, contact_email: string|null, status: string}
     */
    private function present(Organization $organization): array
    {
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'country' => $organization->country,
            'plan' => $organization->plan,
            'contact_email' => $organization->contact_email,
            'status' => $organization->status->value,
        ];
    }
}
