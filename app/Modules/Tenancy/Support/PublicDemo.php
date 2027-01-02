<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Models\User;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;

/**
 * LP2: la Demo que cualquiera prueba desde la página comercial. Sus cuentas (`@prueba.test`) las usa
 * mucha gente a la vez, así que no cambian la cuenta; y la Demo no le escribe a nadie de afuera: solo
 * suma personas `@prueba.test`, no pide soporte ni paga el plan.
 */
final class PublicDemo
{
    /** Los roles que se ofrecen en la página comercial → la cuenta de la Demo. */
    public const array ROLES = [
        'admin' => 'admin',
        'propietario' => 'propietario',
        'guardia' => 'guardia',
    ];

    /** Se ofrece entrar con un clic: `DEMO_PUBLIC` y la administradora Demo ya creada. */
    public static function enabled(): bool
    {
        return (bool) config('platform.demo.public') && self::organizationId() !== null;
    }

    public static function organizationId(): ?int
    {
        $id = Organization::query()->whereHas('plan', fn ($plan) => $plan->where('is_demo', true))->value('id');

        return $id === null ? null : (int) $id;
    }

    public static function email(string $account): string
    {
        return $account.'@'.DemoSeeding::DEMO_DOMAIN;
    }

    public static function isDemoEmail(string $email): bool
    {
        return str_ends_with(mb_strtolower(trim($email)), '@'.DemoSeeding::DEMO_DOMAIN);
    }

    public static function isDemoUser(?User $user): bool
    {
        return $user !== null && self::isDemoEmail((string) $user->email);
    }

    public static function isDemoOrganization(?int $organizationId): bool
    {
        return $organizationId !== null && $organizationId === self::organizationId();
    }

    public static function isDemoCondominium(?int $condominiumId): bool
    {
        if ($condominiumId === null) {
            return false;
        }

        return self::isDemoOrganization((int) Condominium::query()->whereKey($condominiumId)->value('organization_id') ?: null);
    }
}
