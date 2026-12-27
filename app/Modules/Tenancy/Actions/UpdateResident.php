<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\ResidentFlags;
use Illuminate\Support\Facades\DB;

/**
 * C4: cambia la relación, las marcas (principal, contacto de cobro) y las fechas de un residente.
 * La persona no cambia: para eso se quita y se agrega otra. Sí su celular (WP1), si viene.
 */
final class UpdateResident
{
    public function __construct(
        private readonly ResidentFlags $flags,
        private readonly SyncResidentRoles $syncRoles,
    ) {}

    /**
     * @param  array{relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null, until?: string|null, phone?: string|null}  $data  phone ya normalizado; sin la clave, no cambia
     */
    public function handle(UnitResident $resident, array $data): UnitResident
    {
        return DB::transaction(function () use ($resident, $data): UnitResident {
            $resident->fill([
                'relation' => ResidentRelation::from($data['relation']),
                'since' => $data['since'] ?? null,
                'until' => $data['until'] ?? null,
            ]);

            $this->flags->apply($resident, (bool) ($data['is_primary'] ?? false), (bool) ($data['is_billing_contact'] ?? false));

            if (array_key_exists('phone', $data)) {
                $resident->user->forceFill(['phone' => $data['phone']])->save();
            }

            $this->syncRoles->handle($resident->user);

            return $resident;
        });
    }
}
