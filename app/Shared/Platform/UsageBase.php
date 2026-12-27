<?php

declare(strict_types=1);

namespace App\Shared\Platform;

use Carbon\CarbonImmutable;

/**
 * PL2 (doc 21): la base del cobro por uso de la plataforma, la cuota ordinaria que cada condominio
 * emitió en un mes. La implementa Billing y la usa Tenancy al generar los cobros, así ninguno de los
 * dos módulos lee las tablas del otro.
 */
interface UsageBase
{
    /**
     * Por condominio con cuota ordinaria emitida en el mes: unidades con cargo y total emitido en
     * centavos. Los condominios sin nada emitido no aparecen.
     *
     * @param  list<int>  $condominiumIds
     * @return array<int, array{units: int, base: int}>
     */
    public function forPeriod(array $condominiumIds, CarbonImmutable $period): array;
}
