<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Datos del condominio activo que necesitan otros módulos: nombre y dirección (para los recibos), su
 * ciudad (SC1: las empresas de servicios de ahí van primero),
 * moneda, zona horaria y el mes en curso en esa zona (el primer día). Falla si no hay condominio activo.
 */
final class DescribeActiveCondominium
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array{id: int, organization_id: int, name: string, address: string|null, city: string|null, currency: string, timezone: string, current_month: CarbonImmutable}
     */
    public function handle(): array
    {
        $condominium = Condominium::query()->findOrFail($this->tenant->idOrFail());

        return [
            'id' => $condominium->id,
            'organization_id' => $condominium->organization_id,
            'name' => $condominium->name,
            'address' => $condominium->address,
            'city' => $condominium->city,
            'currency' => $condominium->currency,
            'timezone' => $condominium->timezone,
            'current_month' => CarbonImmutable::now($condominium->timezone)->startOfMonth()->startOfDay(),
        ];
    }
}
