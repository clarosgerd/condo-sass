<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\SubmitPaymentRequest;
use App\Modules\Billing\Http\Controllers\SignedDocumentController;
use App\Modules\Billing\Http\Requests\PaymentRequestSubmission;
use App\Modules\Billing\Http\Resources\PaymentRequestResource;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Support\CollectionQr;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * I1: el residente informa un pago con comprobante (`POST /api/v1/payment-requests`, multipart),
 * ve lo que mandó (`GET`) y la cuenta del condominio a la que paga (`GET /api/v1/bank-account`).
 */
#[Group('Cobranza', weight: 3)]
final class PaymentRequestController extends Controller
{
    /**
     * Mis solicitudes de pago, de la más nueva a la más vieja.
     */
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request): AnonymousResourceCollection
    {
        $requests = PaymentRequest::query()
            ->with('payment')
            ->where('submitted_by', $request->user()?->getAuthIdentifier())
            ->orderByDesc('id')
            ->cursorPaginate(UnitFilter::limit($request))
            ->withQueryString();

        return PaymentRequestResource::collection($requests);
    }

    /**
     * Informar un pago. Multipart: unit_id, method (transfer, deposit o qr), amount ("150.50"), paid_on
     * (AAAA-MM-DD), reference, notes y receipt (foto o PDF).
     */
    public function store(PaymentRequestSubmission $request, SubmitPaymentRequest $submit): JsonResponse
    {
        $created = $submit->handle((int) $request->user()?->getAuthIdentifier(), $request->submissionData());

        return PaymentRequestResource::make($created->load('payment'))->response()->setStatusCode(201);
    }

    /**
     * La cuenta del condominio para pagar (null si la administración todavía no la cargó). `qr` es la
     * imagen del QR propio del condominio, por una URL firmada que vence a los minutos; null si no
     * tiene o venció. El monto lo escribe la persona en la app de su banco.
     */
    public function bankAccount(CollectionQr $qr): JsonResponse
    {
        $account = BankAccount::query()->first();
        $usable = $qr->usable();

        return response()->json(['data' => $account === null ? null : [
            ...$account->present(),
            'qr' => $usable === null ? null : [
                'image' => SignedDocumentController::qrUrl($usable),
                'valid_until' => $usable->qr_expires_on?->toDateString(),
            ],
        ]]);
    }
}
