<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Billing\Http\Requests\StartQrRequest;
use App\Modules\Billing\Support\PayableCharges;
use App\Modules\Payments\Actions\FindPaymentAccount;
use App\Modules\Tenancy\Actions\DescribeUnits;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * W1 (PAY-02): el residente elige hasta qué cargo pagar y genera el QR. Desde ahí sigue en la pantalla
 * del cobro (Payments).
 */
final class QrPaymentController extends Controller
{
    public function create(int $unit, DescribeUnits $units, FindPaymentAccount $accounts): Response
    {
        abort_if($accounts->handle() === null, 404);

        return Inertia::render('condominium/billing/my-payments/pay', [
            'unit' => ['id' => $unit, 'code' => $units->handle([$unit])[$unit]['code'] ?? '—'],
            'charges' => PayableCharges::forUnit($unit),
        ]);
    }

    public function store(StartQrRequest $request, int $unit, StartQrPayment $start): RedirectResponse
    {
        $intent = $start->handle((int) $request->user()?->id, $unit, $request->integer('last_charge_id'));

        return to_route('condominium.payments.show', $intent->id);
    }
}
