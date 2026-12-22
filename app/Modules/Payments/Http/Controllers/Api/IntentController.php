<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Actions\CloseIntent;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Http\Resources\IntentResource;
use App\Modules\Payments\Models\PaymentIntent;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Validation\ValidationException;

/**
 * W1: un cobro por QR propio. Se genera con `POST /units/{unit}/qr`.
 */
#[Group('Cobranza', weight: 3)]
final class IntentController extends Controller
{
    /**
     * En qué está un QR que generé. Consultalo cada 5 segundos mientras esté `pending`.
     */
    public function show(PaymentIntent $intent): IntentResource
    {
        return new IntentResource($intent);
    }

    /**
     * Cancelar un QR sin pagar. Si ya se había pagado, vuelve con `status` paid.
     */
    public function cancel(PaymentIntent $intent, CloseIntent $close): IntentResource
    {
        try {
            $close->handle($intent->id, IntentStatus::Cancelled);
        } catch (ProviderUnavailable) {
            throw ValidationException::withMessages(['qr' => __('El banco no responde. Probá de nuevo en unos minutos.')]);
        }

        return new IntentResource($intent->refresh());
    }
}
