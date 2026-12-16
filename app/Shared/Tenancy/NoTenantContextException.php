<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use RuntimeException;

/**
 * Se lanza cuando se intenta tocar datos de negocio sin un condominio activo.
 */
final class NoTenantContextException extends RuntimeException
{
    public function __construct(string $message = 'No hay un condominio activo en este contexto.')
    {
        parent::__construct($message);
    }
}
