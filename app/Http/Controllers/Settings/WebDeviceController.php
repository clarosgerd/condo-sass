<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Devices\RegisterDevice;
use App\Enums\DevicePlatform;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\Push\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Push web: activar y desactivar los avisos en este navegador. El dispositivo queda anotado en la
 * sesión, para retirarlo al salir (ForgetWebDevice).
 */
final class WebDeviceController extends Controller
{
    public const string SESSION_KEY = 'push_device_id';

    /** Datos de Firebase, para renovar el registro sin mandarlos en todas las páginas. */
    public function show(): JsonResponse
    {
        return response()->json(['config' => WebPush::config()]);
    }

    public function store(Request $request, RegisterDevice $register): Response
    {
        /** @var array{token: string} $data */
        $data = $request->validate(['token' => ['required', 'string', 'max:512']]);
        $previous = $request->session()->get(self::SESSION_KEY);

        [$device] = $register->handle(
            $this->user($request), null, DevicePlatform::Web, trim($data['token']), is_int($previous) ? $previous : null,
        );
        $request->session()->put(self::SESSION_KEY, $device->id);

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $this->user($request)->deviceTokens()->whereKey($request->session()->pull(self::SESSION_KEY))->delete();

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
