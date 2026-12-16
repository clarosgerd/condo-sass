<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use RuntimeException;

/**
 * Se lanza cuando se intenta crear un registro asignado a un condominio distinto
 * del activo.
 */
final class TenantMismatchException extends RuntimeException
{
    public function __construct(int $expected, int $given)
    {
        parent::__construct(
            "Registro asignado al condominio {$given}, pero el condominio activo es {$expected}."
        );
    }
}
