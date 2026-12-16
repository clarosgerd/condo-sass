<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Devices\RegisterDevice;
use App\Enums\DevicePlatform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegisterDeviceRequest;
use App\Http\Resources\Api\V1\DeviceResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * D5: registrar y retirar el token push del dispositivo. No necesita `X-Condominium-Id`: el
 * dispositivo es del usuario, no de un condominio.
 */
final class DeviceController extends Controller
{
    public function store(RegisterDeviceRequest $request, RegisterDevice $register): JsonResponse
    {
        $user = $this->user($request);
        $session = $user->currentAccessToken();
        // Solo se registra desde una sesión de la app (token de Sanctum), no desde la web.
        abort_unless($session instanceof PersonalAccessToken, 403);

        /** @var array{platform: string, token: string} $data */
        $data = $request->validated();

        [$device, $created] = $register->handle($user, $session, DevicePlatform::from($data['platform']), trim($data['token']));

        return (new DeviceResource($device))->response()->setStatusCode($created ? 201 : 200);
    }

    /** Retira un token push propio; el de otra cuenta responde 404, como si no existiera. */
    public function destroy(Request $request, int $device): Response
    {
        $this->user($request)->deviceTokens()->findOrFail($device)->delete();

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
