<?php

declare(strict_types=1);

namespace App\Shared\Phone;

/**
 * Teléfono para WhatsApp, guardado con el código de país: "+59171234567". Acepta espacios, guiones,
 * paréntesis y el 00 del prefijo internacional; un número de 8 dígitos sin código se toma de Bolivia
 * (+591). Con el código, entre 8 y 15 dígitos (E.164).
 */
final class PhoneNumber
{
    public const string DEFAULT_COUNTRY = '591';

    public const int LOCAL_DIGITS = 8;

    /** El número normalizado, o null si viene vacío o no parece un teléfono. */
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || preg_match('/^\+?[\d\s().-]+$/', $value) !== 1) {
            return null;
        }

        $international = str_starts_with($value, '+');
        $digits = (string) preg_replace('/\D/', '', $value);

        if (! $international && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $international = true;
        }

        if (! $international && strlen($digits) === self::LOCAL_DIGITS) {
            $digits = self::DEFAULT_COUNTRY.$digits;
        }

        if (strlen($digits) < 8 || strlen($digits) > 15 || str_starts_with($digits, '0')) {
            return null;
        }

        return '+'.$digits;
    }

    /** Lo que pide el enlace de WhatsApp: solo los dígitos, con el código de país. */
    public static function digits(string $phone): string
    {
        return ltrim($phone, '+');
    }

    /** Para mostrar: "+591 71234567". */
    public static function format(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        $digits = self::digits($phone);

        return str_starts_with($digits, self::DEFAULT_COUNTRY)
            ? '+'.self::DEFAULT_COUNTRY.' '.substr($digits, strlen(self::DEFAULT_COUNTRY))
            : '+'.$digits;
    }
}
