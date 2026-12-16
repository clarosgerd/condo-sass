<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\UserInvitation;
use App\Modules\Tenancy\Support\InvitationMailer;
use Illuminate\Validation\ValidationException;

/**
 * C7: invita a una persona al condominio activo con un rol y, si es residente, una vivienda. Manda
 * el enlace por correo y lo devuelve (una sola vez) para que la administración pueda compartirlo
 * por otro medio. Solo se guarda el hash del token.
 */
final class InviteMember
{
    public function __construct(private readonly InvitationMailer $mailer) {}

    /**
     * @param  array{email: string, role: string, unit_id?: int|string|null}  $data
     * @return array{UserInvitation, string} la invitación y el enlace
     */
    public function handle(array $data, User $inviter): array
    {
        $email = mb_strtolower(trim($data['email']));
        $role = CondominiumRole::from($data['role']);

        $pending = UserInvitation::query()
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->exists();

        if ($pending) {
            throw ValidationException::withMessages([
                'email' => __('Ya hay una invitación pendiente para ese correo: reenviala desde la lista.'),
            ]);
        }

        $unitId = $data['unit_id'] ?? null;

        if ($role->isResident() && ($unitId === null || $unitId === '')) {
            throw ValidationException::withMessages(['unit_id' => __('Elegí la unidad del propietario o inquilino.')]);
        }

        $token = UserInvitation::newToken();

        $invitation = UserInvitation::query()->create([
            'email' => $email,
            'role' => $role,
            'unit_id' => $role->isResident() ? (int) $unitId : null,
            'token_hash' => UserInvitation::hashToken($token),
            'expires_at' => now()->addDays(UserInvitation::EXPIRES_IN_DAYS),
            'invited_by' => $inviter->id,
        ]);

        return [$invitation, $this->mailer->send($invitation, $token)];
    }
}
