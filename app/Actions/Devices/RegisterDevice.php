<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Enums\DevicePlatform;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * D5: registra (o refresca) el token push del dispositivo de la sesión actual.
 *
 * - Una sesión tiene un solo token push: si FCM lo rotó, el anterior se borra.
 * - Si el token ya estaba en otra sesión u otra cuenta (el celular cambió de usuario), pasa a
 *   esta: ese celular ahora es de quien acaba de entrar.
 * - Es idempotente: repetir el registro solo actualiza `last_seen_at`.
 */
final class RegisterDevice
{
    /**
     * @return array{0: DeviceToken, 1: bool} el token y si es nuevo
     */
    public function handle(User $user, PersonalAccessToken $session, DevicePlatform $platform, string $token): array
    {
        return DB::transaction(function () use ($user, $session, $platform, $token): array {
            DeviceToken::query()
                ->where('personal_access_token_id', $session->getKey())
                ->where('token', '!=', $token)
                ->delete();

            $existed = DeviceToken::query()->where('token', $token)->exists();

            // Un solo INSERT … ON CONFLICT: dos registros simultáneos del mismo token no chocan.
            DeviceToken::query()->upsert(
                [[
                    'user_id' => $user->id,
                    'personal_access_token_id' => $session->getKey(),
                    'platform' => $platform->value,
                    'token' => $token,
                    'last_seen_at' => now(),
                ]],
                ['token'],
                ['user_id', 'personal_access_token_id', 'platform', 'last_seen_at'],
            );

            return [DeviceToken::query()->where('token', $token)->firstOrFail(), ! $existed];
        });
    }
}
