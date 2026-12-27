<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\ResidentFlags;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * C4: agrega un residente a una vivienda del condominio activo.
 *
 * Cada residente es un usuario: si ya hay uno con ese correo se usa ese; si no, se crea una cuenta
 * sin contraseña conocida (entra con "olvidé mi contraseña" hasta que lleguen las invitaciones, C7).
 * Ser residente le da acceso al condominio con el rol que corresponde (SyncResidentRoles).
 */
final class AddResident
{
    public function __construct(
        private readonly ResidentFlags $flags,
        private readonly SyncResidentRoles $syncRoles,
    ) {}

    /**
     * @param  array{name: string, email: string, relation: string, is_primary?: bool, is_billing_contact?: bool, since?: string|null, phone?: string|null}  $data  phone ya normalizado (PhoneNumber); si viene, reemplaza el de la persona
     */
    public function handle(Unit $unit, array $data): UnitResident
    {
        return DB::transaction(function () use ($unit, $data): UnitResident {
            $email = mb_strtolower(trim($data['email']));

            $user = User::query()->where('email', $email)->first()
                ?? User::query()->create(['name' => trim($data['name']), 'email' => $email, 'password' => Str::random(64)]);

            if ($unit->residents()->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['email' => __('Esa persona ya figura en esta unidad.')]);
            }

            if (($data['phone'] ?? null) !== null) {
                $user->forceFill(['phone' => $data['phone']])->save();
            }

            $resident = new UnitResident([
                'unit_id' => $unit->id,
                'user_id' => $user->id,
                'relation' => ResidentRelation::from($data['relation']),
                'since' => $data['since'] ?? null,
            ]);

            $this->flags->apply($resident, (bool) ($data['is_primary'] ?? false), (bool) ($data['is_billing_contact'] ?? false));
            $this->syncRoles->handle($user);

            return $resident;
        });
    }
}
