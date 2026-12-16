<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exceptions;

use DomainException;

/**
 * D7: la cuenta no se puede eliminar (hoy, solo la de un superadmin: dejaría la plataforma sin
 * quien la administre).
 */
final class CannotDeleteAccount extends DomainException
{
    public static function superadmin(): self
    {
        return new self(__('Una cuenta de superadmin no se puede eliminar.'));
    }
}
