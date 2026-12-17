<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Datos de ejemplo de cobranza (03-modelo-de-datos.md §10). Corre después de TenancyDemoSeeder.
 *
 * - E1: además de EXPEN (de sistema, la crea el alta del condominio), las cuentas EXTRA y AGUA.
 * - E3: EXPEN reparte Bs. 4.000 por alícuota desde junio de 2026 y Bs. 4.400 desde diciembre;
 *   EXTRA cobra Bs. 150 fijos desde octubre, con un ajuste a Bs. 75 en la primera vivienda. AGUA
 *   no tiene tarifa: se carga por consumo (F4).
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

    public function run(RunForEachCondominium $forEach, SaveAccountRate $saveRate, ListBillableUnits $units): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($saveRate, $units): void {
            foreach (self::ACCOUNTS as $code => $name) {
                Account::query()->firstOrCreate(['code' => $code], ['name' => $name, 'type' => AccountType::Income]);
            }

            $expen = Account::query()->where('code', 'EXPEN')->sole();
            $extra = Account::query()->where('code', 'EXTRA')->sole();

            if ($expen->rates()->exists() || $extra->rates()->exists()) {
                return;
            }

            $rate = fn (string $month, RateMethod $method, int $amount, array $overrides = []) => [
                'effective_from' => CarbonImmutable::parse($month.'-01'),
                'method' => $method, 'amount' => $amount, 'amounts_by_type' => null, 'overrides' => $overrides,
            ];

            $saveRate->handle($expen, $rate('2026-06', RateMethod::Aliquot, 400_000));
            $saveRate->handle($expen, $rate('2026-12', RateMethod::Aliquot, 440_000));

            $first = $units->handle()[0]['id'] ?? null;
            $saveRate->handle($extra, $rate('2026-10', RateMethod::Fixed, 15_000, $first === null ? [] : [$first => 7_500]));
        });
    }
}
