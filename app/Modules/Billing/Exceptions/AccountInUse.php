<?php

declare(strict_types=1);

namespace App\Modules\Billing\Exceptions;

use RuntimeException;

/** Una cuenta con tarifas (o, desde F2, cargos) no se borra: se desactiva. */
final class AccountInUse extends RuntimeException
{
    public function __construct(string $code)
    {
        parent::__construct(__('La cuenta :code ya tiene tarifas: desactivala en lugar de borrarla.', ['code' => $code]));
    }
}
