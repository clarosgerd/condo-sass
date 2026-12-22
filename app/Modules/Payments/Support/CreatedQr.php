<?php

declare(strict_types=1);

namespace App\Modules\Payments\Support;

/**
 * V1: un QR recién generado. La imagen va como data URI.
 */
final readonly class CreatedQr
{
    public function __construct(public string $providerId, public string $image) {}
}
