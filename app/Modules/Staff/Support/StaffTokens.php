<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

/**
 * @internal PE3: los tokens de la credencial del personal y del QR del condominio. 32 bytes al azar en
 * base64 para URL (43 caracteres); se reconocen por su SHA-256, el mismo que calcula la portería sin
 * conexión.
 */
final class StaffTokens
{
    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** El token de lo que leyó la cámara, si trae el prefijo esperado. */
    public static function fromContent(string $presented, string $prefix): ?string
    {
        $presented = trim($presented);

        if (! str_starts_with($presented, $prefix)) {
            return null;
        }

        $token = substr($presented, strlen($prefix));

        return preg_match('/^[A-Za-z0-9_-]{43}$/', $token) === 1 ? $token : null;
    }
}
