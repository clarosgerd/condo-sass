<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * V1: en qué está el QR según el proveedor.
 */
enum RemoteState: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
}
