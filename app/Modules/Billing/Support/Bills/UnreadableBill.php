<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support\Bills;

use RuntimeException;

/** SP6: la factura no se pudo leer (la IA no respondió con el esquema). Se carga a mano. */
final class UnreadableBill extends RuntimeException {}
