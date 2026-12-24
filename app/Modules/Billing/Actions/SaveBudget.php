<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Budget;
use App\Modules\Billing\Support\Budgets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PR1 (PRE-01): guarda el presupuesto de un año: la versión en curso si está en borrador u observada,
 * o la primera si todavía no hay ninguna. Las líneas se reemplazan enteras; un mes en cero no guarda
 * fila. Solo cuentas de ingreso y de egreso (la custodia no es del condominio); una cuenta inactiva
 * se acepta si ya estaba en el presupuesto. Años: el anterior, el actual y el siguiente.
 */
final class SaveBudget
{
    /**
     * @param  list<array{account_id: int, amounts: list<int>}>  $lines  doce montos por cuenta, enero primero
     */
    public function handle(int $year, array $lines, ?string $notes = null): Budget
    {
        Budgets::assertYear($year);

        try {
            return DB::transaction(function () use ($year, $lines, $notes): Budget {
                $budget = Budget::query()->where('year', $year)->open()->lockForUpdate()->first();

                if ($budget === null && Budget::query()->where('year', $year)->exists()) {
                    throw ValidationException::withMessages(['lines' => __('El presupuesto de :year ya está aprobado: reformulalo para cambiarlo.', ['year' => $year])]);
                }

                if ($budget !== null && ! $budget->status->isEditable()) {
                    throw ValidationException::withMessages(['lines' => __('El presupuesto espera la aprobación del directorio: no se cambia.')]);
                }

                $budget ??= new Budget(['year' => $year, 'version' => 1, 'status' => BudgetStatus::Draft]);
                $current = $budget->exists ? array_values($budget->lines()->distinct()->pluck('account_id')->map(fn (mixed $id): int => (int) $id)->all()) : [];
                $this->assertAccounts($lines, $current);

                $budget->fill(['notes' => $notes === null || trim($notes) === '' ? null : trim($notes)])->save();
                $budget->lines()->delete();

                $rows = [];

                foreach ($lines as $line) {
                    foreach ($line['amounts'] as $index => $amount) {
                        if ($amount < 0) {
                            throw ValidationException::withMessages(['lines' => __('Los montos no pueden ser negativos.')]);
                        }

                        if ($amount > 0 && $index < 12) {
                            $rows[] = ['account_id' => $line['account_id'], 'month' => $index + 1, 'amount' => $amount];
                        }
                    }
                }

                $budget->lines()->createMany($rows);

                return $budget->load('lines');
            });
        } catch (UniqueConstraintViolationException) {
            // Otra carga del mismo año ganó la carrera.
            throw ValidationException::withMessages(['lines' => __('Alguien más está cargando el presupuesto de :year. Volvé a abrirlo.', ['year' => $year])]);
        }
    }

    /**
     * @param  list<array{account_id: int, amounts: list<int>}>  $lines
     * @param  list<int>  $current  las cuentas que ya estaban
     */
    private function assertAccounts(array $lines, array $current): void
    {
        $ids = array_column($lines, 'account_id');

        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['lines' => __('Una cuenta aparece dos veces.')]);
        }

        $accounts = Account::query()->whereKey($ids)->get(['id', 'type', 'is_active'])->keyBy('id');

        foreach ($ids as $id) {
            $account = $accounts->get($id);

            if ($account === null || ! in_array($account->type, [AccountType::Income, AccountType::Expense], true)
                || (! $account->is_active && ! in_array($id, $current, true))) {
                throw ValidationException::withMessages(['lines' => __('Elegí cuentas de ingreso o de egreso activas del condominio.')]);
            }
        }
    }
}
