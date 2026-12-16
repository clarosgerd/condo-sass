<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Enums;

use App\Modules\Tenancy\Authorization\CondominiumRole;

enum ResidentRelation: string
{
    case Owner = 'owner';
    case Tenant = 'tenant';
    case Family = 'family';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Propietario'),
            self::Tenant => __('Inquilino'),
            self::Family => __('Familiar'),
        };
    }

    /** Rol que le da al residente en el condominio. */
    public function role(): CondominiumRole
    {
        return match ($this) {
            self::Owner => CondominiumRole::Owner,
            self::Tenant, self::Family => CondominiumRole::Tenant,
        };
    }
}
