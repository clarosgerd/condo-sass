<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Support\CondominiumData;

/**
 * C2: ajustes del condominio (nombre, moneda, zona horaria, etiqueta de la unidad, dirección). No
 * cambia de administradora.
 */
final class UpdateCondominium
{
    /**
     * @param  array{name: string, country: string, currency: string, timezone: string, unit_label: string, address?: string|null, city?: string|null}  $data
     */
    public function handle(Condominium $condominium, array $data): Condominium
    {
        $condominium->fill(CondominiumData::from($data))->save();

        return $condominium;
    }
}
