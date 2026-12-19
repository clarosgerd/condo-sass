<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use Illuminate\Support\Facades\Crypt;
use Ramsey\Uuid\Uuid;

/**
 * N1: el token del QR. Son los 16 bytes del public_id más 16 de su firma HMAC, en base64 para URL
 * (43 caracteres). No se guarda: se vuelve a armar cada vez que el residente abre la invitación, y
 * quien lee la base no puede fabricar uno sin la clave de la app.
 */
final class InvitationToken
{
    private const int SIGNATURE_BYTES = 16;

    public static function make(string $publicId): string
    {
        $id = Uuid::fromString($publicId)->getBytes();

        return rtrim(strtr(base64_encode($id.self::sign($id, Crypt::getKey())), '+/', '-_'), '=');
    }

    /** El public_id, o null si el token está mal formado o la firma no es nuestra. */
    public static function read(string $token): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) !== 1) {
            return null;
        }

        $bytes = base64_decode(strtr($token, '-_', '+/'), true);

        if ($bytes === false || strlen($bytes) !== 16 + self::SIGNATURE_BYTES) {
            return null;
        }

        $id = substr($bytes, 0, 16);

        // También con las claves anteriores (APP_PREVIOUS_KEYS): rotar la clave no rompe los QR ya enviados.
        foreach (Crypt::getAllKeys() as $key) {
            if (hash_equals(self::sign($id, $key), substr($bytes, 16))) {
                return Uuid::fromBytes($id)->toString();
            }
        }

        return null;
    }

    private static function sign(string $id, string $key): string
    {
        return substr(hash_hmac('sha256', 'visit-invitation|'.$id, $key, true), 0, self::SIGNATURE_BYTES);
    }
}
