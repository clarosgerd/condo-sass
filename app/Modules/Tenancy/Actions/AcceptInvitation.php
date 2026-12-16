<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Models\UserInvitation;
use App\Shared\Tenancy\CondominiumScope;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * C7: el invitado acepta. Personal: recibe el rol en el condominio. Residente: queda en la vivienda
 * con la relación de su rol, y eso le da el rol (SyncResidentRoles). Como el enlace llegó a su
 * correo, el correo queda verificado.
 *
 * La invitación se bloquea mientras se acepta: dos clics no la usan dos veces.
 */
final class AcceptInvitation
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AddMember $addMember,
        private readonly SyncResidentRoles $syncResidentRoles,
    ) {}

    public function handle(UserInvitation $invitation, User $user): void
    {
        DB::transaction(function () use ($invitation, $user): void {
            /** @var UserInvitation $locked */
            $locked = UserInvitation::query()
                ->withoutGlobalScope(CondominiumScope::class)
                ->whereKey($invitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['invitation' => __('La invitación ya no es válida.')]);
            }

            if (! $locked->isFor($user)) {
                throw ValidationException::withMessages(['invitation' => __('La invitación es para otro correo.')]);
            }

            $this->tenant->run($locked->condominium_id, function () use ($locked, $user): void {
                if ($locked->role->isResident() && $locked->unit_id !== null) {
                    $unit = Unit::query()->findOrFail($locked->unit_id);
                    $relation = $locked->role === CondominiumRole::Owner ? ResidentRelation::Owner : ResidentRelation::Tenant;

                    UnitResident::query()->firstOrCreate(
                        ['unit_id' => $unit->id, 'user_id' => $user->id],
                        ['relation' => $relation],
                    );

                    $this->syncResidentRoles->handle($user);
                } else {
                    $this->addMember->handle($locked->condominium, $user, $locked->role);
                }

                $locked->accepted_at = now();
                $locked->save();
            });

            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }
        });
    }
}
