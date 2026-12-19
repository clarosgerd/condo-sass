<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\RevokeVisitInvitation;
use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Http\Requests\AdministrationInvitationRequest;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Access\Support\InvitationView;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * O3 (ACC-09): la administración ve las invitaciones vigentes de todo el condominio e invita para
 * cualquier unidad. De las de los residentes ve quién viene, a dónde y cuándo; ni el QR, ni el
 * código, ni el CI. La autorización va en cada ruta (`can:`).
 */
final class AdministrationInvitationController extends Controller
{
    public function index(Request $request, ListActiveUnits $units, DescribeUnits $describe, InvitationView $view): Response
    {
        $listing = Listing::fromRequest($request, ['valid_from' => 'valid_from', 'valid_until' => 'valid_until', 'name' => 'name'], defaultSort: 'valid_from');
        $unitId = $request->integer('unit') ?: null;

        $query = VisitInvitation::query()->with('host:id,name')->open()
            ->when($unitId !== null, fn ($query) => $query->where('unit_id', $unitId));
        $listing->search($query, ['name']);
        $listing->sort($query)->orderBy('id');

        $page = $listing->paginate($query);
        $described = $describe->handle(array_values($page->getCollection()->map(fn (VisitInvitation $item): int => $item->unit_id)->all()));

        return Inertia::render('condominium/access/guests/index', [
            'invitations' => $page->through(fn (VisitInvitation $item) => [
                ...$view->row($item, $described[$item->unit_id]['code'] ?? null),
                'host' => $item->hostLabel(),
                'can_open' => Gate::allows('manage', $item),
            ]),
            'filters' => [...$listing->filters(), 'unit' => $unitId],
            'units' => array_map(fn (array $unit) => [
                'value' => $unit['id'],
                'label' => $unit['resident'] === null ? $unit['code'] : $unit['code'].' · '.$unit['resident'],
            ], $units->handle()),
            'types' => VisitType::options(),
            'defaults' => $view->defaults(),
            'max_uses' => AdministrationInvitationRequest::MAX_USES,
        ]);
    }

    public function store(AdministrationInvitationRequest $request, CreateVisitInvitation $create): RedirectResponse
    {
        $invitation = $create->handle($request->invitationData(), (int) $request->user()?->id, byAdministration: true);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitación lista. Compartila con la visita.')]);

        return to_route('condominium.access.guests.show', $invitation);
    }

    public function show(VisitInvitation $visitInvitation, InvitationView $view): Response
    {
        return Inertia::render('condominium/access/guests/show', $view->detail($visitInvitation));
    }

    public function destroy(VisitInvitation $visitInvitation, RevokeVisitInvitation $revoke): RedirectResponse
    {
        Inertia::flash('toast', $revoke->handle($visitInvitation)
            ? ['type' => 'success', 'message' => __('Invitación anulada: ya no sirve en portería.')]
            : ['type' => 'info', 'message' => __('Esa invitación ya no estaba vigente.')]);

        return to_route('condominium.access.guests.index');
    }
}
