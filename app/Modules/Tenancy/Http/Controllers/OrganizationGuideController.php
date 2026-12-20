<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use App\Modules\Tenancy\Support\OrganizationUsage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * X5: primeros pasos de una administradora nueva. Es el manual: cada paso se marca hecho con lo que
 * ya cargó. Cruza sus condominios, por eso cuenta con el query builder.
 */
final class OrganizationGuideController extends Controller
{
    /** La primera que tiene a cargo, como en Plan y pagos. */
    public function index(#[CurrentUser] User $user): Response
    {
        $organization = Organization::query()
            ->whereIn('id', OrganizationManager::query()->where('user_id', $user->id)->select('organization_id'))
            ->orderBy('name')->firstOrFail();

        return $this->show($organization);
    }

    public function show(Organization $organization): Response
    {
        $condominiums = $organization->condominiums()->orderBy('name')->get(['id', 'name']);
        $ids = $condominiums->pluck('id')->all();
        $units = DB::table('units')->whereIn('condominium_id', $ids)->where('is_active', true)
            ->whereIn('type', OrganizationUsage::BILLABLE_TYPES)
            ->groupBy('condominium_id')->selectRaw('condominium_id, count(*) as total')->pluck('total', 'condominium_id');
        $members = DB::table('memberships')->whereIn('condominium_id', $ids)->where('status', Membership::STATUS_ACTIVE)
            ->groupBy('condominium_id')->selectRaw('condominium_id, count(*) as total')->pluck('total', 'condominium_id');
        $invitations = DB::table('user_invitations')->whereIn('condominium_id', $ids)->whereNull('accepted_at')->where('expires_at', '>', now())
            ->groupBy('condominium_id')->selectRaw('condominium_id, count(*) as total')->pluck('total', 'condominium_id');

        return Inertia::render('organization/guide', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'status' => $organization->status->value],
            'can_create' => $organization->isActive(),
            'condominiums' => $condominiums->map(fn ($condominium): array => [
                'id' => $condominium->id,
                'name' => $condominium->name,
                'units' => (int) ($units[$condominium->id] ?? 0),
                // Quien lo creó ya es miembro: cuenta la gente que sumó después.
                'members' => (int) ($members[$condominium->id] ?? 0),
                'invitations' => (int) ($invitations[$condominium->id] ?? 0),
            ])->values(),
        ]);
    }
}
