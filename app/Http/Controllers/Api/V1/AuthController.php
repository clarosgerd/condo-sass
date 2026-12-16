<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * D3: sesión de la app móvil con tokens de Sanctum, uno por dispositivo.
 */
final class AuthController extends Controller
{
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

    /** Cierra la sesión de este dispositivo. Con la sesión web no hay token que revocar. */
    public function logout(Request $request): Response
    {
        $token = $this->user($request)->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    /** Cierra la sesión en todos los dispositivos. */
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
