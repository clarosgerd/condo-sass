<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se creó un condominio. Se despacha dentro de la transacción del alta: lo que hagan los módulos
 * al escucharlo (las cuentas de sistema de cobranza, por ejemplo) queda en la misma transacción.
 */
final readonly class CondominiumCreated
{
    use Dispatchable;

    public function __construct(public int $condominiumId) {}
}
