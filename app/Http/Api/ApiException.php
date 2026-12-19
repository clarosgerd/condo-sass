<?php

declare(strict_types=1);

namespace App\Http\Api;

use RuntimeException;

/**
 * D3: error de la API con su código propio (ver 04-api-movil.md §4), por ejemplo
 * `two_factor_required`. Lo dibuja ApiErrorRenderer.
 */
final class ApiException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
