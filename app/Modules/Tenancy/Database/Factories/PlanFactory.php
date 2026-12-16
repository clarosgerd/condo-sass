<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Database\Factories;

use App\Modules\Tenancy\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Plan '.fake()->unique()->numberBetween(1, 99999),
            'max_units' => 100,
            'monthly_price' => null,
            'currency' => 'BOB',
            'is_active' => true,
        ];
    }

    public function unlimited(): static
    {
        return $this->state(['max_units' => null]);
    }
}
