<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Datos de ejemplo de cobranza (03-modelo-de-datos.md §10). Corre después de TenancyDemoSeeder.
 *
 * - E1: además de EXPEN (de sistema, la crea el alta del condominio), las cuentas EXTRA y AGUA.
 *
 * Idempotente: lo que ya existe no se repite.
 */
final class BillingDemoSeeder extends Seeder
{
    /** @var array<string, string> */
    private const array ACCOUNTS = [
        'EXTRA' => 'Cuotas extraordinarias',
        'AGUA' => 'Consumo de agua',
    ];

    public function run(RunForEachCondominium $forEach): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function (): void {
            foreach (self::ACCOUNTS as $code => $name) {
                Account::query()->firstOrCreate(['code' => $code], ['name' => $name, 'type' => AccountType::Income]);
            }
        });
    }
}
