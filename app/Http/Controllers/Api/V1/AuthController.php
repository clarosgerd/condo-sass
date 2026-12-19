<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as DocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * D3: sesión de la app móvil con tokens de Sanctum, uno por dispositivo.
 */
#[Group('Sesión', weight: 0)]
final class AuthController extends Controller
{
    /**
     * Iniciar sesión.
     *
     * Devuelve un token para `Authorization: Bearer`. Volver a entrar con el mismo `device_name`
     * reemplaza el token anterior de ese dispositivo. Errores propios (403): `email_unverified`,
     * `two_factor_required`.
     */
    #[DocResponse(403, 'Correo sin verificar (`email_unverified`) o cuenta con verificación en dos pasos (`two_factor_required`)')]
    public function login(LoginRequest $request): JsonResponse
    {
        /** @var array{email: string, password: string, device_name: string} $data */
        $data = $request->validated();

        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($data['email']))])->first();

        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if (! $user->hasVerifiedEmail()) {
            throw new ApiException(403, 'email_unverified', __('Verificá tu correo antes de entrar desde la app.'));
        }

        // La verificación en dos pasos todavía no está en la API: quien la activó entra por la web.
        if ($user->two_factor_confirmed_at !== null) {
            throw new ApiException(403, 'two_factor_required', __('Tu cuenta usa verificación en dos pasos; por ahora entrá desde la web.'));
        }

        $device = trim($data['device_name']);
        $user->tokens()->where('name', $device)->delete();

        $expiresAt = now()->addDays((int) config('sanctum.device_token_days', 90));
        $token = $user->createToken($device, ['*'], $expiresAt);

        return new JsonResponse([
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toIso8601ZuluString(),
                'user' => new UserResource($user),
            ],
        ], 201);
    }

    /**
     * Cerrar sesión en este dispositivo.
     *
     * Revoca el token actual y borra el token push de este dispositivo.
     */
    public function logout(Request $request): Response
    {
        $token = $this->user($request)->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    /**
     * Cerrar sesión en todos los dispositivos.
     */
    public function logoutAll(Request $request): Response
    {
        $this->user($request)->tokens()->delete();

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
