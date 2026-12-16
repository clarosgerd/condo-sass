<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Database\Factories;

use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Crea viviendas del condominio activo: usarla dentro de TenantContext::run().
 *
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('?-###')),
            'block' => null,
            'type' => UnitType::Dwelling,
            'is_active' => true,
        ];
    }
}
