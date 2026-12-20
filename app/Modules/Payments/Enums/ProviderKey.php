<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * V1: con quién se cobra. SIP está declarado, pero no se puede usar hasta el bloque Y.
 */
enum ProviderKey: string
{
    case Sip = 'sip';
    case Simulated = 'simulated';

    public function label(): string
    {
        return match ($this) {
            self::Sip => __('SIP'),
            self::Simulated => __('Simulado'),
        };
    }
}
