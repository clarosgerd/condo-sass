<?php

declare(strict_types=1);

namespace App\Shared\Platform;

use Carbon\CarbonImmutable;

/**
 * PL2 (doc 21) y SP2 (doc 22): la base del cobro por uso de la plataforma, lo que cada condominio
 * recaudó en un mes. La implementa Billing y la usa Tenancy al generar los cobros, así ninguno de los
 * dos módulos lee las tablas del otro.
 */
interface UsageBase
{
    /**
     * Por condominio que recaudó algo en el mes: viviendas que pagaron y total recaudado en centavos.
     * Los condominios sin nada recaudado no aparecen.
     *
     * @param  list<int>  $condominiumIds
     * @return array<int, array{units: int, base: int}>
     */
    public function forPeriod(array $condominiumIds, CarbonImmutable $period): array;
}
