<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Organization;

/**
 * TEN-01: el superadmin da de alta una administradora. Nace activa.
 *
 * La autorización (OrganizationPolicy::create) y la validación (Form Request) las hace quien la
 * llama: el controller web o el de la API. La Action solo ejecuta el caso de uso.
 */
final class CreateOrganization
{
    /**
     * @param  array{name: string, country?: string, plan_id?: int|null, contact_email?: string|null}  $data
     */
    public function handle(array $data): Organization
    {
        return Organization::query()->create([
            'name' => trim($data['name']),
            'country' => strtoupper($data['country'] ?? 'BO'),
            'plan_id' => $data['plan_id'] ?? null,
            'contact_email' => isset($data['contact_email']) ? mb_strtolower(trim($data['contact_email'])) : null,
        ]);
    }
}
