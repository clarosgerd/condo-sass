<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Http\Resources\ResidentVisitResource;
use App\Modules\Access\Listings\ResidentVisits;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Q2 (ACC-12): quiénes entraron, para el residente.
 */
#[Group('Visitas', weight: 4)]
final class ResidentVisitController extends Controller
{
    /**
     * Las visitas de mi vivienda y las que invité, de la más nueva a la más vieja.
     *
     * No incluye las que invitó otro residente de la vivienda ni las de antes de vivir ahí. Nunca lleva
     * el CI ni la placa.
     */
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request, ResidentVisits $visits): AnonymousResourceCollection
    {
        return ResidentVisitResource::collection(
            $visits->query((int) $request->user()?->getAuthIdentifier())
                ->cursorPaginate(max(1, min(100, $request->integer('limit', 20))))
                ->withQueryString(),
        );
    }
}
