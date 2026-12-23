<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Support\Funds;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * FO1 (FON-03): cambia el fondo con el que se pagó un egreso, o se lo saca (`null`). Solo mientras
 * su mes esté abierto y si no está anulado; el fondo nuevo tiene que alcanzar.
 */
final class ChangeExpenseFund
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function handle(Expense $expense, ?int $fundId): Expense
    {
        if ($expense->voided_at !== null) {
            throw ValidationException::withMessages(['fund_id' => __('Un egreso anulado no se cambia de fondo.')]);
        }

        if (MonthlyReports::for($expense->spent_on)?->status->isLocked() === true) {
            throw ValidationException::withMessages(['fund_id' => __('La rendición de :month ya está cerrada: no se cambia el fondo.', ['month' => $expense->spent_on->translatedFormat('F \d\e Y')])]);
        }

        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();

        return DB::transaction(function () use ($expense, $fundId, $today): Expense {
            if ($fundId !== null && $fundId !== $expense->fund_id) {
                $fund = Funds::lockForSpending($fundId, $expense->spent_on, 'fund_id');
                Funds::assertCovers($fund, $expense->amount, $today, 'fund_id');
            }

            $expense->forceFill(['fund_id' => $fundId])->save();

            return $expense;
        });
    }
}
