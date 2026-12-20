<?php

declare(strict_types=1);

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/**
 * V2: el proveedor no se puede usar en este entorno, como el simulador en producción.
 */
final class ProviderDisabled extends RuntimeException {}
