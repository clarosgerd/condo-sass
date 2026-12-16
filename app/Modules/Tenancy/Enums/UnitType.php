<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Enums;

enum UnitType: string
{
    case Dwelling = 'dwelling';
    case Administration = 'administration';
    case Common = 'common';
    case Commercial = 'commercial';
}
