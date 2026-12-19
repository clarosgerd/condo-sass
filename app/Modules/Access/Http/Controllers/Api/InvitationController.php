<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\RevokeVisitInvitation;
use App\Modules\Access\Http\Requests\VisitInvitationRequest;
use App\Modules\Access\Http\Resources\VisitInvitationResource;
use App\Modules\Access\Models\VisitInvitation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * N3 (ACC-09): las invitaciones del residente desde la app. Mismas acciones, validaciones y permisos
 * que "Mis visitas".
 */
#[Group('Visitas', weight: 4)]
final class InvitationController extends Controller
{
    /**
     * Mis invitaciones, de la más nueva a la más vieja.
     */
    #[QueryParameter('open', description: 'Con `1`, solo las vigentes y programadas.', type: 'boolean', default: false)]
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request): AnonymousResourceCollection
    {
        $invitations = VisitInvitation::query()
            ->where('host_id', $request->user()?->getAuthIdentifier())
            ->when($request->boolean('open'), fn ($query) => $query->open())
            ->orderByDesc('id')
            ->cursorPaginate(max(1, min(100, $request->integer('limit', 20))))
            ->withQueryString();

        return VisitInvitationResource::collection($invitations);
    }

    /**
     * Invitar. `valid_from` y `valid_until` con zona son ese instante; sin zona, la hora del
     * condominio. Duran hasta 30 días. `max_uses` mayor que 1 es una invitación grupal.
     */
    public function store(VisitInvitationRequest $request, CreateVisitInvitation $create): JsonResponse
    {
        $invitation = $create->handle($request->invitationData(), (int) $request->user()?->getAuthIdentifier());

        return VisitInvitationResource::make($invitation)->response()->setStatusCode(201);
    }

    /**
     * Una invitación mía.
     */
    public function show(VisitInvitation $visitInvitation): VisitInvitationResource
    {
        return VisitInvitationResource::make($visitInvitation);
    }

    /**
     * Anular una invitación. Si ya se usó, venció o estaba anulada, la devuelve como está.
     */
    public function destroy(VisitInvitation $visitInvitation, RevokeVisitInvitation $revoke): VisitInvitationResource
    {
        $revoke->handle($visitInvitation);

        return VisitInvitationResource::make($visitInvitation->refresh());
    }
}
