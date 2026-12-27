<?php

declare(strict_types=1);

namespace App\Shared\Platform;

use Carbon\CarbonImmutable;

/**
 * PL3 (doc 21): la morosidad de los residentes de cada condominio, solo en totales, para el tablero de
 * la plataforma. La implementa Billing y la usa Tenancy, así ninguno lee las tablas del otro.
 */
interface ResidentDebt
{
    /**
     * Por condominio: deuda vencida (centavos), unidades con algo vencido, y lo emitido y lo cobrado
     * del mes de `$today`. Los condominios sin cargos no aparecen.
     *
     * @param  list<int>  $condominiumIds
     * @return array<int, array{overdue: int, units_overdue: int, issued: int, collected: int}>
     */
    public function forCondominiums(array $condominiumIds, CarbonImmutable $today): array;
}
