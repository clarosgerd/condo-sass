<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use Illuminate\Validation\ValidationException;

/**
 * X1: suma a una persona como responsable de una administradora. Tiene que tener cuenta. Si ya lo era,
 * no cambia nada.
 */
final class AddOrganizationManager
{
    public function handle(Organization $organization, string $email): OrganizationManager
    {
        $user = User::query()->where('email', mb_strtolower(trim($email)))->first()
            ?? throw ValidationException::withMessages(['email' => __('Nadie tiene una cuenta con ese correo.')]);

        return OrganizationManager::query()->firstOrCreate(['organization_id' => $organization->id, 'user_id' => $user->id]);
    }
}
