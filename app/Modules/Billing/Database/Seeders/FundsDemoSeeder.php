<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Actions\RegisterFundTransfer;
use App\Modules\Billing\Actions\SaveFund;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\Payment;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Membership;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * FO1: en la demo, un fondo de reserva que alimentan las cuotas extraordinarias, con saldo inicial
 * y meta desde el primer mes con movimientos, y algo apartado a mano del saldo libre. No repite si
 * ya hay fondos.
 */
class FundsDemoSeeder extends Seeder
{
    public const int OPENING = 300_000;

    public const int TARGET = 1_000_000;

    public const int SET_ASIDE = 100_000;

    public function run(RunForEachCondominium $forEach, SaveFund $save, RegisterFundTransfer $transfer, DescribeActiveCondominium $condominium): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($save, $transfer, $condominium): void {
            if (Fund::query()->exists()) {
                return;
            }

            $first = collect([Payment::query()->min('paid_on'), Expense::query()->min('spent_on')])->filter()->min();

            if ($first === null) {
                return;
            }

            $start = CarbonImmutable::parse((string) $first)->startOfMonth();
            $extra = Account::query()->where('code', 'EXTRA')->value('id');
            $fund = $save->handle(null, [
                'name' => 'Fondo de reserva',
                'description' => 'Para imprevistos grandes: bombas, ascensor, filtraciones.',
                'target' => self::TARGET,
                'opening_balance' => self::OPENING,
                'starts_on' => $start,
                'account_ids' => $extra === null ? [] : [(int) $extra],
            ]);

            $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
            $on = $today->startOfMonth()->max($start);
            $accountant = Membership::query()->where('condominium_id', app(TenantContext::class)->idOrFail())
                ->whereHas('user', fn ($query) => $query->where('email', 'contador@demo.test'))->value('user_id');

            $transfer->handle([
                'fund_id' => $fund->id, 'direction' => 'in', 'amount' => self::SET_ASIDE, 'transferred_on' => $on,
                'reason' => 'Aporte del mes que aprobó el directorio.',
            ], $accountant === null ? null : (int) $accountant);
        });
    }
}
