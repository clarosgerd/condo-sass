<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Exceptions\CannotDeleteAccount;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\OrganizationManager;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\RoleAudit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * D7: elimina la cuenta del usuario (lo pide la tienda de apps; también se usa desde la web).
 *
 * La fila no se borra: la referencian la auditoría y, más adelante, pagos y asientos. En cambio:
 *
 * 1. En cada condominio deja sus viviendas y roles (queda en la auditoría de ese condominio) y la
 *    membresía inactiva.
 * 2. Revoca las sesiones de la app (con sus tokens push), las passkeys y las sesiones web.
 * 3. Anonimiza nombre y correo, y deja una contraseña que nadie conoce.
 *
 * La auditoría anterior se conserva tal cual: registra quién hizo qué y cuándo.
 */
final class DeleteAccount
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(User $user): void
    {
        if ($user->is_superadmin) {
            throw CannotDeleteAccount::superadmin();
        }

        DB::transaction(function () use ($user): void {
            $memberships = Membership::query()->where('user_id', $user->id)->orderBy('id')->get();

            foreach ($memberships as $membership) {
                $this->tenant->run($membership->condominium_id, fn () => $this->leave($user, $membership));
            }

            // X1: uno por uno, para la auditoría.
            OrganizationManager::query()->where('user_id', $user->id)->get()->each(fn (OrganizationManager $manager) => $manager->delete());

            $user->tokens()->delete();
            DB::table('passkeys')->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $user->forceFill([
                'name' => __('Cuenta eliminada'),
                'email' => "eliminada-{$user->id}@cuentas.invalid",
                'phone' => null,
                'password' => Str::password(64),
                'email_verified_at' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'remember_token' => null,
                'anonymized_at' => now(),
            ])->save();
        });
    }

    private function leave(User $user, Membership $membership): void
    {
        // Uno por uno, para que cada baja quede en la auditoría del condominio.
        UnitResident::query()->where('user_id', $user->id)->orderBy('id')->get()
            ->each(fn (UnitResident $resident) => $resident->delete());

        $user->unsetRelation('roles')->unsetRelation('permissions');

        foreach ($user->getRoleNames() as $name) {
            $user->removeRole($name);
            $role = CondominiumRole::tryFrom($name);

            if ($role !== null) {
                RoleAudit::removed($membership, $user, $role);
            }
        }

        $user->unsetRelation('roles')->unsetRelation('permissions');

        $membership->status = Membership::STATUS_INACTIVE;
        $membership->save();
    }
}
