<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Api;

use App\Http\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Http\Resources\ChargeResource;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Support\ResidentPortal;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * I1: `GET /api/v1/charges?unit_id=&status=`, los cargos de las unidades del usuario, del más nuevo
 * al más viejo. `status`: pending, partial, paid, void u open (pendientes y parciales).
 */
#[Group('Cobranza', weight: 3)]
final class ChargeController extends Controller
{
    /**
     * Cargos de mis unidades.
     */
    #[QueryParameter('unit_id', description: 'Una de mis unidades. Sin esto, todas.', type: 'integer')]
    #[QueryParameter('status', description: 'pending, partial, paid, void u open.', type: 'string')]
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request, ResidentPortal $portal): AnonymousResourceCollection
    {
        $unitIds = UnitFilter::resolve($request, $portal);
        $status = $request->query('status');
        $statuses = match (true) {
            $status === null || $status === '' => null,
            $status === 'open' => [ChargeStatus::Pending, ChargeStatus::Partial],
            is_string($status) && ChargeStatus::tryFrom($status) !== null => [ChargeStatus::from($status)],
            default => throw new ApiException(422, 'validation_failed', __('Estado desconocido: pending, partial, paid, void u open.')),
        };

        $charges = Charge::query()
            ->with(['account:id,code,name,service_type', 'reading'])
            ->whereIn('unit_id', $unitIds)
            ->when($statuses !== null, fn ($query) => $query->whereIn('status', $statuses))
            ->orderByDesc('period')->orderByDesc('id')
            ->cursorPaginate(UnitFilter::limit($request))
            ->withQueryString();

        return ChargeResource::collection($charges);
    }
}
