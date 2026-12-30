<?php

declare(strict_types=1);

namespace App\Shared\Phone;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Un teléfono que PhoneNumber entiende. Vacío pasa: el campo es opcional.
 */
final class PhoneRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || PhoneNumber::normalize($value) === null) {
            $fail(__('Escribí un teléfono válido: 8 dígitos para Bolivia, o con el código de país (+54 9 11 1234 5678).'));
        }
    }
}
