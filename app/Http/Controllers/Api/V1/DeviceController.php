<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Devices\RegisterDevice;
use App\Enums\DevicePlatform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegisterDeviceRequest;
use App\Http\Resources\Api\V1\DeviceResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as DocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * D5: registrar y retirar el token push del dispositivo. No necesita `X-Condominium-Id`: el
 * dispositivo es del usuario, no de un condominio.
 */
#[Group('Dispositivos', weight: 1)]
final class DeviceController extends Controller
{
    /**
     * Registrar el token push del dispositivo.
     *
     * Se llama al entrar y cada vez que FCM entregue un token nuevo. Es idempotente: 201 la primera
     * vez, 200 las siguientes. Solo funciona con un token de la app (no con la sesión web).
     */
    #[DocResponse(201, 'Registrado por primera vez', type: 'array{data: DeviceResource}')]
    #[DocResponse(200, 'Ya estaba registrado: se refrescó `last_seen_at`', type: 'array{data: DeviceResource}')]
    #[DocResponse(403, 'Con la sesión web: hace falta un token de la app')]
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

    /**
     * Retirar un token push.
     *
     * Solo los propios; uno de otra cuenta responde 404, como si no existiera.
     */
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
