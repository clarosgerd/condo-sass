<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Condominium;

/**
 * PE1: los condominios de una administradora, para asignarles su personal. No depende del condominio
 * activo: la administradora trabaja con todos los suyos.
 */
final class ListOrganizationCondominiums
{
    /** @return list<array{id: int, name: string}> */
    public function handle(int $organizationId): array
    {
        return array_values(Condominium::query()
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Condominium $condominium): array => ['id' => $condominium->id, 'name' => $condominium->name])
            ->all());
    }
}
