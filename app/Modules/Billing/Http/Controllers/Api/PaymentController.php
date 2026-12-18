<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Http\Controllers\SignedDocumentController;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Support\ResidentPortal;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * I1: `GET /api/v1/payments?unit_id=` (los abonos de las unidades del usuario) y
 * `GET /api/v1/payments/{id}/receipt` (URL firmada del recibo en PDF).
 */
#[Group('Cobranza', weight: 3)]
final class PaymentController extends Controller
{
    /**
     * Abonos de mis unidades.
     */
    #[QueryParameter('unit_id', description: 'Una de mis unidades. Sin esto, todas.', type: 'integer')]
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request, ResidentPortal $portal): AnonymousResourceCollection
    {
        $payments = ResidentPortal::payments(UnitFilter::resolve($request, $portal))
            ->cursorPaginate(UnitFilter::limit($request))
            ->withQueryString();

        return PaymentResource::collection($payments);
    }

    /**
     * Recibo de un abono: una URL firmada que vence en unos minutos.
     */
    public function receipt(Payment $payment): JsonResponse
    {
        return response()->json(['data' => SignedDocumentController::receiptUrl($payment)]);
    }
}
