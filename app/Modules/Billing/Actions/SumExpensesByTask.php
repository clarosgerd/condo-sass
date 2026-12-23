<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Expense;

/**
 * RE5 (EGR-06, REP-10): lo gastado en cada tarea del condominio activo (egresos sin anular, de
 * cualquier fecha), para el costo del mantenimiento.
 */
final class SumExpensesByTask
{
    /**
     * @param  list<int>  $taskIds
     * @return array<int, int> tarea → centavos
     */
    public function handle(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        return Expense::query()->active()->whereIn('task_id', $taskIds)
            ->groupBy('task_id')->selectRaw('task_id, sum(amount) as total')
            ->toBase()->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->task_id => (int) $row->total])
            ->all();
    }
}
