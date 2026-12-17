<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se va a borrar una vivienda (DeleteUnit). Se despacha antes del borrado y dentro de su
 * transacción: un módulo que tenga datos de esa vivienda (la cobranza, por ejemplo) lo impide
 * lanzando una ValidationException con el motivo, y la vivienda queda como estaba.
 */
final readonly class UnitDeleting
{
    use Dispatchable;

    public function __construct(public int $condominiumId, public int $unitId) {}
}
