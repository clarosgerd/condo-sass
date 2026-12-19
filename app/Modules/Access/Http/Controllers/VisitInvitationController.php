<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\RevokeVisitInvitation;
use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Http\Requests\VisitInvitationRequest;
use App\Modules\Access\Listings\ResidentVisits;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Access\Support\InvitationView;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * N1 (ACC-09): "Mis visitas", las invitaciones del residente en el condominio activo. La
 * autorización va en cada ruta (`can:`).
 */
final class VisitInvitationController extends Controller
{
    /** Las terminadas que se muestran (las más nuevas). */
    private const int PAST_LIMIT = 20;

    /** Q2: los últimos ingresos; el resto, en su propia pantalla. */
    private const int ENTRIES_LIMIT = 5;

    public function index(Request $request, ListResidentUnits $residentUnits, DescribeUnits $describe, InvitationView $view, ResidentVisits $visits): Response
    {
        $userId = (int) $request->user()?->id;
        $open = VisitInvitation::query()->hostedBy($userId)->open()
            ->orderBy('valid_from')->orderBy('id')->get();
        $past = VisitInvitation::query()->hostedBy($userId)->whereKeyNot($open->modelKeys())
            ->orderByDesc('valid_until')->orderByDesc('id')->limit(self::PAST_LIMIT)->get();
        $described = $describe->handle(array_values($open->concat($past)->map(fn (VisitInvitation $item): int => $item->unit_id)->all()));
        $row = fn (VisitInvitation $item): array => $view->row($item, $described[$item->unit_id]['code'] ?? null);

        return Inertia::render('condominium/access/invitations/index', [
            'open' => $open->map($row)->values(),
            'past' => $past->map($row)->values(),
            'entries' => $visits->rows($visits->query($userId)->limit(self::ENTRIES_LIMIT)->get()),
            'units' => array_map(fn (array $unit) => ['value' => $unit['id'], 'label' => $unit['code']], $residentUnits->handle($userId)),
            'types' => VisitType::options(),
            'defaults' => $view->defaults(),
            'max_uses' => VisitInvitationRequest::MAX_USES,
        ]);
    }

    public function store(VisitInvitationRequest $request, CreateVisitInvitation $create): RedirectResponse
    {
        $invitation = $create->handle($request->invitationData(), (int) $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitación lista. Compartila con tu visita.')]);

        return to_route('condominium.access.invitations.show', $invitation);
    }

    public function show(VisitInvitation $visitInvitation, InvitationView $view): Response
    {
        return Inertia::render('condominium/access/invitations/show', $view->detail($visitInvitation));
    }

    public function destroy(VisitInvitation $visitInvitation, RevokeVisitInvitation $revoke): RedirectResponse
    {
        Inertia::flash('toast', $revoke->handle($visitInvitation)
            ? ['type' => 'success', 'message' => __('Invitación anulada: ya no sirve en portería.')]
            : ['type' => 'info', 'message' => __('Esa invitación ya no estaba vigente.')]);

        return to_route('condominium.access.invitations.index');
    }
}
