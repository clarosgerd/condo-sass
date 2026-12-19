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
}
