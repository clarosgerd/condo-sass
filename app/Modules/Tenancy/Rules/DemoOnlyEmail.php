<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Rules;

use App\Modules\Tenancy\Support\DemoSeeding;
use App\Modules\Tenancy\Support\PublicDemo;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * LP2: en la Demo solo se suman cuentas `@prueba.test`, para que nadie la use para mandarle
 * invitaciones a un correo real. Sin administradora indicada, mira la del condominio activo.
 */
final readonly class DemoOnlyEmail implements ValidationRule
{
    public function __construct(private ?int $organizationId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $demo = $this->organizationId !== null
            ? PublicDemo::isDemoOrganization($this->organizationId)
            : PublicDemo::isDemoCondominium(app(TenantContext::class)->id());

        if ($demo && is_string($value) && $value !== '' && ! PublicDemo::isDemoEmail($value)) {
            $fail(__('En la demo solo se suman cuentas @:domain.', ['domain' => DemoSeeding::DEMO_DOMAIN]));
        }
    }
}
