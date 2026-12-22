<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Billing\Http\Requests\StartQrRequest;
use App\Modules\Billing\Support\PayableCharges;
use App\Modules\Payments\Actions\FindPaymentAccount;
use App\Modules\Payments\Http\Resources\IntentResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

/**
 * W1 (PAY-02): pagar una unidad por QR desde la app.
 */
#[Group('Cobranza', weight: 3)]
final class QrPaymentController extends Controller
{
    /**
     * Lo que se puede pagar de mi unidad.
     *
     * Los cargos van del más antiguo al más nuevo, que es el orden en que se cubren: se elige hasta cuál
     * pagar y entran todos los anteriores. `total` es la suma hasta ese cargo, en centavos. Si
     * `available` es false, el condominio no tiene pago automático: se paga como indica `/bank-account`.
     */
    public function show(int $unit, FindPaymentAccount $accounts): JsonResponse
    {
        return response()->json(['data' => [
            'available' => $accounts->handle() !== null,
            'charges' => PayableCharges::forUnit($unit),
        ]]);
    }

    /**
     * Generar el QR, hasta el cargo `last_charge_id`. Reemplaza al que tuviera sin pagar.
     */
    public function store(StartQrRequest $request, int $unit, StartQrPayment $start): JsonResponse
    {
        $intent = $start->handle((int) $request->user()?->getAuthIdentifier(), $unit, $request->integer('last_charge_id'));

        return (new IntentResource($intent))->response()->setStatusCode(201);
    }
}
