<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * V3: qué pasó con un aviso del proveedor.
 */
enum NoticeResult: string
{
    case Received = 'received';
    case Processed = 'processed';
    /** El cobro ya estaba registrado. */
    case Duplicate = 'duplicate';
    /** Al consultar, el proveedor dice que todavía no está pagado. */
    case Unconfirmed = 'unconfirmed';
    /** Sin las credenciales que corresponden. No se procesa. */
    case Rejected = 'rejected';
    case Failed = 'failed';
}
