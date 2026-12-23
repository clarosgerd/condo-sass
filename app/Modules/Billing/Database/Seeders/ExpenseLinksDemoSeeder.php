<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Staff\Actions\ListCondominiumStaff;
use App\Modules\Tasks\Actions\ListTaskOptions;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * RE5: en la demo, egresos aplicados a tareas (EGR-06) y el sueldo de Rosa Mamani como gasto fijo
 * (PER-10). Va después de las tareas y del personal; no repite si ya hay egresos con tarea.
 */
class ExpenseLinksDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, RegisterExpense $register, ListTaskOptions $tasks, ListCondominiumStaff $staff): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($register, $tasks, $staff): void {
            $maintenance = Account::query()->where('code', 'MANT')->value('id');

            if ($maintenance === null || Expense::query()->whereNotNull('task_id')->exists()) {
                return;
            }

            $task = function (string $title) use ($tasks): ?int {
                foreach ($tasks->handle() as $option) {
                    if (str_ends_with($option['label'], ' · '.$title)) {
                        return $option['value'];
                    }
                }

                return null;
            };
            $elevator = $task('El ascensor no funciona');
            $tanks = $task('Limpieza de tanques de agua');

            if ($elevator !== null) {
                $register->handle([
                    'account_id' => (int) $maintenance, 'task_id' => $elevator, 'spent_on' => CarbonImmutable::parse('2026-12-14'),
                    'description' => 'Repuesto del motor del ascensor', 'amount' => 180_000, 'method' => ExpenseMethod::Transfer,
                ]);
            }

            if ($tanks !== null) {
                Expense::query()->active()->where('description', 'Repuesto de la bomba de agua')->update(['task_id' => $tanks]);
                $register->handle([
                    'account_id' => (int) $maintenance, 'task_id' => $tanks, 'spent_on' => CarbonImmutable::parse('2026-12-09'),
                    'description' => 'Cloro y cepillos para los tanques', 'amount' => 12_500, 'method' => ExpenseMethod::Cash,
                ]);
            }

            $cleaning = Account::query()->where('code', 'LIMP')->value('id');
            $rosa = array_search('Rosa Mamani', array_map(fn (string $label): string => explode(' · ', $label)[0], $staff->handle()), true);

            if ($cleaning !== null && $rosa !== false) {
                $salary = ExpenseTemplate::query()->firstOrCreate(['description' => 'Sueldo de limpieza'], [
                    'account_id' => (int) $cleaning, 'staff_member_id' => $rosa, 'amount' => 280_000,
                    'method' => ExpenseMethod::Transfer, 'day' => 5, 'is_active' => true,
                ]);
                $register->handle([
                    'account_id' => (int) $cleaning, 'staff_member_id' => $rosa, 'spent_on' => CarbonImmutable::parse('2026-12-05'),
                    'description' => 'Sueldo de limpieza, diciembre', 'amount' => 280_000, 'method' => ExpenseMethod::Transfer,
                    'template_id' => $salary->id, 'period' => CarbonImmutable::parse('2026-12-01'),
                ]);
            }
        });
    }
}
