<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Enums;

/**
 * Estado de una administradora. Una suspendida no puede entrar a sus condominios (TEN-01).
 */
enum OrganizationStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    /** X3: se registró sola y espera el alta. Nadie entra a sus condominios. */
    case Pending = 'pending';
    /** X4: la solicitud se rechazó o venció sin pago. No se activa. */
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Activa'),
            self::Suspended => __('Suspendida'),
            self::Pending => __('En revisión'),
            self::Rejected => __('Rechazada'),
        };
    }
}
