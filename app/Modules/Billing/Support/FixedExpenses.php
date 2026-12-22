<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use Carbon\CarbonImmutable;

/**
 * @internal EG2 (EGR-04): lo que se propone cargar de gastos fijos en un mes. Cada gasto fijo activo
 * con su monto y su fecha (el día del gasto en el mes; si todavía no llegó, hoy). Los que ya tienen
 * egreso en ese mes vienen con el egreso, para no cargarlos dos veces.
 */
final class FixedExpenses
{
    /**
     * @return list<array{template_id: int, description: string, account: string, supplier: string|null, method: string, method_label: string, amount: int, spent_on: string, expense: array{id: int, number: string, amount: int}|null}>
     */
    public static function proposals(CarbonImmutable $month, CarbonImmutable $today): array
    {
        $loaded = Expense::query()
            ->whereNull('voided_at')
            ->whereNotNull('template_id')
            ->where('period', $month->startOfMonth()->toDateString())
            ->get(['id', 'number', 'amount', 'template_id'])
            ->keyBy('template_id');

        $templates = ExpenseTemplate::query()
            ->with(['account:id,code,name', 'supplier:id,name'])
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $loaded->keys()))
            ->orderBy('day')->orderBy('description')->orderBy('id')
            ->get();

        return array_values($templates->map(function (ExpenseTemplate $template) use ($loaded, $month, $today): array {
            $expense = $loaded->get($template->id);
            $date = $template->dateIn($month);

            return [
                'template_id' => $template->id,
                'description' => $template->description,
                'account' => $template->account->code.' · '.$template->account->name,
                'supplier' => $template->supplier?->name,
                'method' => $template->method->value,
                'method_label' => $template->method->label(),
                'amount' => $template->amount,
                'spent_on' => ($date->greaterThan($today) ? $today : $date)->toDateString(),
                'expense' => $expense === null ? null : ['id' => $expense->id, 'number' => $expense->label(), 'amount' => $expense->amount],
            ];
        })->all());
    }

    /** Cuántos gastos fijos activos faltan cargar en el mes (para el panel). */
    public static function pending(CarbonImmutable $month): int
    {
        return ExpenseTemplate::query()
            ->where('is_active', true)
            ->whereDoesntHave('expenses', fn ($query) => $query->whereNull('voided_at')->where('period', $month->startOfMonth()->toDateString()))
            ->count();
    }
}
