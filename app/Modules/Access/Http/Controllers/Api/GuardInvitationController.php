<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\FindVisitInvitation;
use App\Modules\Access\Actions\ListGateInvitations;
use App\Modules\Access\Http\Resources\GuardInvitationResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * O2 (ACC-10): las invitaciones en la app del guardia.
 */
#[Group('Portería', weight: 5)]
final class GuardInvitationController extends Controller
{
    /**
     * Buscar la invitación que presenta la visita: lo que leyó la cámara o el código de 8 caracteres.
     *
     * No registra ni gasta nada. El ingreso se confirma con `POST /guard/visits`, mandando el mismo
     * valor en `invitation`. Si no deja entrar, 422 con el motivo en `fields.invitation`.
     */
    public function scan(Request $request, FindVisitInvitation $find): GuardInvitationResource
    {
        $data = $request->validate(['invitation' => ['required', 'string', 'max:300']]);

        return GuardInvitationResource::make($find->handle($data['invitation'])->load('host:id,name'));
    }

    /**
     * Las invitaciones que sirven hoy, completas y sin paginar, para reconocerlas sin conexión. El
     * servidor vuelve a verificar todo al registrar.
     */
    public function today(ListGateInvitations $invitations): AnonymousResourceCollection
    {
        return GuardInvitationResource::collection($invitations->handle());
    }
}
