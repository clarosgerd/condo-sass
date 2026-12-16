<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Database\Factories;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Administraciones',
            'country' => 'BO',
            'status' => OrganizationStatus::Active,
            'contact_email' => fake()->unique()->safeEmail(),
        ];
    }

    public function suspended(): static
    {
        return $this->state(['status' => OrganizationStatus::Suspended]);
    }
}
