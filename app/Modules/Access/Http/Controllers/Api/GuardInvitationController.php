<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\FindVisitInvitation;
use App\Modules\Access\Http\Resources\GuardInvitationResource;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;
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
    public function today(DescribeActiveCondominium $condominium, ListResidentUnits $residentUnits, ListActiveUnits $activeUnits): AnonymousResourceCollection
    {
        $endOfDay = CarbonImmutable::now($condominium->handle()['timezone'])->endOfDay()->utc();
        $invitations = VisitInvitation::query()->with('host:id,name')->open()
            ->where('valid_from', '<=', $endOfDay)
            ->orderBy('valid_from')->orderBy('id')->get();

        // Las de quien ya no reside en su unidad no abren, igual que al buscarlas. Las de la
        // administración (O3) valen mientras la unidad siga activa.
        $active = array_column($activeUnits->handle(), 'id');
        $units = $invitations->where('by_administration', false)->pluck('host_id')->unique()
            ->mapWithKeys(fn (int $hostId) => [$hostId => array_column($residentUnits->handle($hostId), 'id')]);

        return GuardInvitationResource::collection($invitations
            ->filter(fn (VisitInvitation $invitation) => in_array(
                $invitation->unit_id,
                $invitation->by_administration ? $active : $units[$invitation->host_id],
                true,
            ))
            ->values());
    }
}
