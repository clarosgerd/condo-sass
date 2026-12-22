<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * V1: con quién se cobra. Y1: SIP se usa cuando están configuradas sus direcciones.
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
