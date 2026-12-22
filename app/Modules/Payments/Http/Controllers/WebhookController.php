<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Actions\ReceiveNotice;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Support\Providers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * V3: donde el proveedor avisa que se pagó un QR. Sin sesión: la autorización son las credenciales de
 * la cuenta del cobro. Responde enseguida y el pago se verifica después, en la cola.
 */
final class WebhookController extends Controller
{
    public function __invoke(Request $request, ProviderKey $provider, Providers $providers, ReceiveNotice $receive): JsonResponse
    {
        abort_unless($providers->allows($provider), 404);

        if (! $receive->handle($provider, $request->post(), $request->getUser(), $request->getPassword())) {
            return response()->json(['message' => __('No autorizado.')], 401);
        }

        return response()->json($providers->for($provider)->acknowledgement());
    }
}
