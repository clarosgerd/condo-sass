<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Database\Factories;

use App\Modules\Tenancy\Models\Condominium;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Condominium>
 */
class CondominiumFactory extends Factory
{
    protected $model = Condominium::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => OrganizationFactory::new(),
            'name' => 'Condominio '.fake()->unique()->lastName(),
            'country' => 'BO',
            'currency' => 'BOB',
            'timezone' => 'America/La_Paz',
            'unit_label' => 'vivienda',
        ];
    }
}
