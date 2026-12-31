<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Events\CondominiumCreated;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\CondominiumData;
use Illuminate\Support\Facades\DB;

/**
 * C2: el superadmin da de alta un condominio de una administradora. Opcionalmente le asigna su
 * primer administrador (un usuario que ya existe); las invitaciones por correo llegan en C7.
 * Nace con su unidad "Administración" (C3). Los demás módulos se enteran por CondominiumCreated.
 */
final class CreateCondominium
{
    public function __construct(
        private readonly AddMember $addMember,
        private readonly EnsureAdministrationUnit $administrationUnit,
    ) {}

    /**
     * @param  array{name: string, country: string, currency: string, timezone: string, unit_label: string, address?: string|null, city?: string|null}  $data
     */
    public function handle(Organization $organization, array $data, ?User $admin = null): Condominium
    {
        return DB::transaction(function () use ($organization, $data, $admin): Condominium {
            $condominium = $organization->condominiums()->create(CondominiumData::from($data));
            $this->administrationUnit->handle($condominium);
            CondominiumCreated::dispatch($condominium->id);

            if ($admin !== null) {
                $this->addMember->handle($condominium, $admin, CondominiumRole::Admin);
            }

            return $condominium;
        });
    }
}
