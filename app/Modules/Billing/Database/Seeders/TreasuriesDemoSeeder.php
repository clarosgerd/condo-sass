<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Actions\RegisterTreasuryTransfer;
use App\Modules\Billing\Actions\SaveMonthlyReport;
use App\Modules\Billing\Actions\SaveTreasury;
use App\Modules\Billing\Enums\TreasuryKind;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Billing\Support\TreasuryBalances;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Membership;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * CJ1: en la demo, cada caja con su saldo inicial desde el primer mes con movimientos (así la
 * rendición muestra el detalle por caja; la primera rendición arranca con la misma suma) y un depósito en el banco del efectivo cobrado, al día
 * siguiente del último cobro en efectivo. No repite si alguna caja ya tiene saldo inicial.
 */
class TreasuriesDemoSeeder extends Seeder
{
    public const int CASH_OPENING = 50_000;

    public const int BANK_OPENING = 2_000_000;

    public function run(RunForEachCondominium $forEach, SaveTreasury $save, RegisterTreasuryTransfer $transfer, SaveMonthlyReport $report, DescribeActiveCondominium $condominium): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($save, $transfer, $report, $condominium): void {
            $treasuries = Treasuries::all(activeOnly: true);

            if ($treasuries->contains(fn (Treasury $treasury): bool => $treasury->opening_on !== null)) {
                return;
            }

            $first = collect([Payment::query()->min('paid_on'), Expense::query()->min('spent_on'), Refund::query()->min('refunded_on')])->filter()->min();

            if ($first === null) {
                return;
            }

            $start = CarbonImmutable::parse((string) $first)->startOfMonth();

            $opening = 0;

            foreach ($treasuries as $treasury) {
                $amount = $treasury->kind === TreasuryKind::Cash ? self::CASH_OPENING : ($treasury->isCollection() ? self::BANK_OPENING : 0);
                $save->handle($treasury, ['opening_balance' => $amount, 'opening_on' => $start]);
                $opening += $amount;
            }

            if (MonthlyReport::query()->doesntExist()) {
                $report->handle($start, ['notes' => null, 'opening_balance' => $opening]);
            }

            $cash = $treasuries->first(fn (Treasury $treasury): bool => $treasury->kind === TreasuryKind::Cash);
            $bank = $treasuries->first(fn (Treasury $treasury): bool => $treasury->kind === TreasuryKind::Bank);
            $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
            $last = Payment::query()->where('treasury_id', $cash?->id)->max('paid_on');

            if ($cash === null || $bank === null || $last === null) {
                return;
            }

            $on = CarbonImmutable::parse((string) $last)->addDay()->min($today);

            if (MonthlyReports::for($on)?->status->isLocked() === true) {
                return;
            }

            // Se deposita lo que había en efectivo, redondeado a Bs. 100, dejando un poco en caja.
            $balance = TreasuryBalances::current($on)[$cash->id] ?? 0;
            $amount = intdiv((int) ($balance * 0.8), 10_000) * 10_000;

            if ($amount <= 0) {
                return;
            }

            $admin = Membership::query()->where('condominium_id', app(TenantContext::class)->idOrFail())
                ->whereHas('user', fn ($query) => $query->where('email', 'contador@demo.test'))->value('user_id');

            $transfer->handle([
                'from_treasury_id' => $cash->id, 'to_treasury_id' => $bank->id, 'amount' => $amount, 'transferred_on' => $on,
                'reference' => 'Boleta de depósito 4471', 'notes' => __('Depósito del efectivo cobrado.'),
            ], $admin === null ? null : (int) $admin);
        });
    }
}
