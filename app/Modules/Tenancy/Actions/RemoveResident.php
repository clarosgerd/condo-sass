<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\UnitResident;
use Illuminate\Support\Facades\DB;

/**
 * C4: quita a una persona de una vivienda. Si era su última vivienda en el condominio, pierde el
 * rol de residente (y el acceso, si no tiene otro rol). La cuenta del usuario no se borra.
 */
final class RemoveResident
{
    public function __construct(private readonly SyncResidentRoles $syncRoles) {}

    public function handle(UnitResident $resident): void
    {
        DB::transaction(function () use ($resident): void {
            $user = $resident->user;
            $resident->delete();
            $this->syncRoles->handle($user);
        });
    }
}
