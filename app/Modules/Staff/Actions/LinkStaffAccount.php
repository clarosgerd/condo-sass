<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Models\User;
use App\Modules\Staff\Models\StaffMember;
use Illuminate\Validation\ValidationException;

/**
 * PE3 (PER-06): vincula la ficha con la cuenta de la persona, por su correo, para que marque su propia
 * asistencia. La cuenta tiene que existir y no estar vinculada a otra ficha de la misma administradora.
 * Sin correo, desvincula.
 */
final class LinkStaffAccount
{
    public function handle(StaffMember $member, ?string $email): StaffMember
    {
        if ($email === null || trim($email) === '') {
            $member->forceFill(['user_id' => null])->save();

            return $member;
        }

        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();

        if ($user === null) {
            throw ValidationException::withMessages(['email' => __('No hay una cuenta con ese correo. La persona tiene que registrarse primero.')]);
        }

        $taken = StaffMember::query()->where('organization_id', $member->organization_id)
            ->where('user_id', $user->id)->whereKeyNot($member->id)->first();

        if ($taken !== null) {
            throw ValidationException::withMessages(['email' => __('Esa cuenta ya está vinculada a :name.', ['name' => $taken->name])]);
        }

        $member->forceFill(['user_id' => $user->id])->save();

        return $member;
    }
}
