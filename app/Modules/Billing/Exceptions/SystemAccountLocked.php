<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exceptions;

use RuntimeException;

/** Una cuenta de sistema (EXPEN) no se borra. */
final class SystemAccountLocked extends RuntimeException
{
    public function __construct(string $code)
    {
        parent::__construct(__('La cuenta :code es del sistema y no se puede borrar.', ['code' => $code]));
    }
}
