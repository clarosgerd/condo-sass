<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Actions\ApproveBudget;
use App\Modules\Billing\Actions\SaveBudget;
use App\Modules\Billing\Actions\SubmitBudget;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Budget;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Billing\Support\Budgets;
use App\Modules\Billing\Support\BudgetSuggestions;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Membership;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * PR1: en la demo, el presupuesto de este año aprobado y el del próximo esperando al directorio.
 * Ingresos: lo que emiten las tarifas. Egresos: los gastos fijos activos y Bs. 500 por mes de
 * mantenimiento; el del próximo año, con un 5 % más. El de este año arranca en el primer mes con
 * cargos, para que la ejecución (PR2) compare con lo que hubo. No repite si ya hay presupuestos.
 */
class BudgetsDemoSeeder extends Seeder
{
    public const int MAINTENANCE = 50_000;

    public function run(RunForEachCondominium $forEach, SaveBudget $save, SubmitBudget $submit, ApproveBudget $approve, BudgetSuggestions $suggestions): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($save, $submit, $approve, $suggestions): void {
            if (Budget::query()->exists()) {
                return;
            }

            $year = Budgets::thisYear();
            $first = Charge::query()->min('period');
            $start = $first !== null && CarbonImmutable::parse((string) $first)->year === $year ? CarbonImmutable::parse((string) $first)->month : 1;
            $member = fn (string $email): ?int => Membership::query()->where('condominium_id', app(TenantContext::class)->idOrFail())
                ->whereHas('user', fn ($query) => $query->where('email', $email))->value('user_id');

            foreach ([$year => 100, $year + 1 => 105] as $budgetYear => $percent) {
                $lines = [];

                foreach ($suggestions->for($budgetYear)['rates'] as $accountId => $months) {
                    $lines[$accountId] = $months;
                }

                $expenses = ExpenseTemplate::query()->where('is_active', true)->get()->groupBy('account_id')
                    ->map(fn ($templates): int => (int) $templates->sum('amount'))->all();
                $maintenance = Account::query()->where('code', 'MANT')->value('id');

                if ($maintenance !== null) {
                    $expenses[(int) $maintenance] = ($expenses[(int) $maintenance] ?? 0) + self::MAINTENANCE;
                }

                foreach ($expenses as $accountId => $monthly) {
                    $lines[(int) $accountId] = array_fill(0, 12, intdiv($monthly * $percent, 100));
                }

                // Este año, desde el primer mes con cargos: antes la demo no tiene movimiento.
                if ($budgetYear === $year && $start > 1) {
                    $lines = array_map(fn (array $months): array => array_map(fn (int $amount, int $i): int => $i + 1 < $start ? 0 : $amount, $months, array_keys($months)), $lines);
                }

                $budget = $save->handle($budgetYear, array_map(fn (int $accountId, array $months): array => ['account_id' => $accountId, 'amounts' => $months], array_keys($lines), array_values($lines)),
                    $budgetYear === $year ? null : 'Expensa y gastos fijos con un 5 % más.');
                $submit->handle($budget, $member('contador@demo.test'));

                if ($budgetYear === $year) {
                    $approve->handle($budget, $member('directorio@demo.test'));
                }
            }
        });
    }
}
