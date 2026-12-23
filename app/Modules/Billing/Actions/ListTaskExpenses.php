<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Expense;
use Illuminate\Support\Facades\Gate;

/**
 * RE5 (EGR-06): los egresos aplicados a una tarea del condominio activo y lo que suman (sin los
 * anulados), para la ficha de la tarea. Null si quien pide no ve los egresos. `can_add`: si puede
 * registrar uno.
 */
final class ListTaskExpenses
{
    /**
     * @return array{total: int, can_add: bool, expenses: list<array{id: int, number: string, spent_on: string, description: string, supplier: string|null, amount: int}>}|null
     */
    public function handle(int $taskId): ?array
    {
        if (! Gate::allows('viewAny', Expense::class)) {
            return null;
        }

        $expenses = Expense::query()->active()->where('task_id', $taskId)
            ->with('supplier:id,name')
            ->orderBy('spent_on')->orderBy('number')
            ->get();

        return [
            'total' => (int) $expenses->sum('amount'),
            'can_add' => Gate::allows('create', Expense::class),
            'expenses' => array_values($expenses->map(fn (Expense $expense): array => [
                'id' => $expense->id,
                'number' => $expense->label(),
                'spent_on' => $expense->spent_on->toDateString(),
                'description' => $expense->description,
                'supplier' => $expense->supplier?->name,
                'amount' => $expense->amount,
            ])->all()),
        ];
    }
}
