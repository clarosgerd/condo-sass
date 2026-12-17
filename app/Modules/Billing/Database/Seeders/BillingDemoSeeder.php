<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\Payment;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Datos de ejemplo de cobranza (03-modelo-de-datos.md §10). Corre después de TenancyDemoSeeder.
 *
 * - E1: además de EXPEN (de sistema, la crea el alta del condominio), las cuentas EXTRA y AGUA.
 * - E3: EXPEN reparte Bs. 4.000 por alícuota desde junio de 2026 y Bs. 4.400 desde diciembre;
 *   EXTRA cobra Bs. 150 fijos desde octubre, con un ajuste a Bs. 75 en la primera vivienda. AGUA
 *   no tiene tarifa: se carga por consumo (F4).
 * - F2: cargos de EXPEN y EXTRA de octubre a diciembre de 2026, con su débito en el libro.
 * - G1: abonos variados, de a cuatro viviendas: una paga todo y le queda Bs. 100 a favor, otra paga
 *   octubre y noviembre, otra solo octubre y otra no paga nada.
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

    /** @var list<string> */
    private const array CHARGE_MONTHS = ['2026-10', '2026-11', '2026-12'];

    public function run(RunForEachCondominium $forEach, SaveAccountRate $saveRate, ListBillableUnits $units, GenerateCharges $generate, RegisterPayment $pay): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($saveRate, $units, $generate, $pay): void {
            foreach (self::ACCOUNTS as $code => $name) {
                Account::query()->firstOrCreate(['code' => $code], ['name' => $name, 'type' => AccountType::Income]);
            }

            $expen = Account::query()->where('code', 'EXPEN')->sole();
            $extra = Account::query()->where('code', 'EXTRA')->sole();

            if (! $expen->rates()->exists() && ! $extra->rates()->exists()) {
                $this->seedRates($saveRate, $units, $expen, $extra);
            }

            if (! ChargeBatch::query()->exists()) {
                foreach (self::CHARGE_MONTHS as $month) {
                    foreach ([$expen, $extra] as $account) {
                        try {
                            $generate->handle($account, CarbonImmutable::parse($month.'-01'));
                        } catch (ValidationException) {
                            // Sin tarifa en ese mes, o sin unidades que cobren: no hay cargos de ejemplo.
                        }
                    }
                }
            }

            if (! Payment::query()->exists()) {
                $this->seedPayments($pay, $units);
            }
        });
    }

    private function seedPayments(RegisterPayment $pay, ListBillableUnits $units): void
    {
        foreach ($units->handle() as $i => $unit) {
            $owed = fn (array $months): int => (int) Charge::query()
                ->where('unit_id', $unit['id'])
                ->whereIn('period', array_map(fn (string $month) => $month.'-01', $months))
                ->where('status', '!=', 'void')
                ->sum('amount');

            [$amount, $paidOn, $method] = match ($i % 4) {
                0 => [$owed(self::CHARGE_MONTHS) + 10_000, '2026-12-05', PaymentMethod::Transfer],
                1 => [$owed(['2026-10', '2026-11']), '2026-11-28', PaymentMethod::Cash],
                2 => [$owed(['2026-10']), '2026-10-20', PaymentMethod::Deposit],
                default => [0, '', PaymentMethod::Cash],
            };

            if ($amount > 0) {
                $pay->handle([
                    'unit_id' => $unit['id'], 'method' => $method, 'amount' => $amount,
                    'paid_on' => CarbonImmutable::parse($paidOn), 'reference' => $method === PaymentMethod::Cash ? null : 'DEMO-'.($i + 1),
                ]);
            }
        }
    }

    private function seedRates(SaveAccountRate $saveRate, ListBillableUnits $units, Account $expen, Account $extra): void
    {
        $rate = fn (string $month, RateMethod $method, int $amount, array $overrides = []) => [
            'effective_from' => CarbonImmutable::parse($month.'-01'),
            'method' => $method, 'amount' => $amount, 'amounts_by_type' => null, 'overrides' => $overrides,
        ];

        $saveRate->handle($expen, $rate('2026-06', RateMethod::Aliquot, 400_000));
        $saveRate->handle($expen, $rate('2026-12', RateMethod::Aliquot, 440_000));

        $first = $units->handle()[0]['id'] ?? null;
        $saveRate->handle($extra, $rate('2026-10', RateMethod::Fixed, 15_000, $first === null ? [] : [$first => 7_500]));
    }
}
