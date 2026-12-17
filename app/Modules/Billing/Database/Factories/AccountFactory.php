<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Factories;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Crea cuentas del condominio activo: usarla dentro de TenantContext::run().
 *
 * @extends Factory<Account>
 */
class AccountFactory extends Factory
{
    protected $model = Account::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('????')),
            'name' => ucfirst(fake()->sentence(2, false)),
            'type' => AccountType::Income,
            'is_active' => true,
        ];
    }
}
