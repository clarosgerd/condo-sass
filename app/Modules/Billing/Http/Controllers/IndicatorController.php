<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Support\ChargeSummary;
use App\Modules\Billing\Support\DebtStatus;
use App\Modules\Billing\Support\IncomeAccountOptions;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H3 (BIL-13): indicadores de cobranza. Salen de las mismas consultas que los listados, así los
 * números son los mismos:
 *
 * - Del período (año, mes y cuenta, como el resumen de cargos): cobrado, impagas y recuperación.
 * - De hoy (cuenta, como el estado de deudas): viviendas en mora, deuda y su antigüedad.
 *
 * La autorización va en la ruta (`can:`).
 */
final class IndicatorController extends Controller
{
    public function __invoke(Request $request, ListBillableUnits $units, DescribeActiveCondominium $condominium): Response
    {
        $accounts = IncomeAccountOptions::get(onlyActive: false);
        $accountId = collect($accounts)->firstWhere('value', $request->integer('account'))['value'] ?? null;
        $years = ChargeSummary::years();
        $year = in_array($request->integer('year'), $years, true) ? $request->integer('year') : null;
        $month = $request->integer('month');
        $month = $month >= 1 && $month <= 12 ? $month : null;

        $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
        $tolerance = BillingSettings::current()->delinquency_tolerance_months;
        $unitIds = array_column($units->handle(), 'id');

        return Inertia::render('condominium/billing/indicators', [
            'period' => ChargeSummary::overall($year, $month, $accountId),
            'debts' => DebtStatus::totals(DebtStatus::perUnit($today, $accountId), $unitIds, $tolerance),
            'aging' => DebtStatus::aging($today, $unitIds, $accountId),
            'filters' => ['year' => $year, 'month' => $month, 'account' => $accountId],
            'years' => $years,
            'accounts' => $accounts,
            'tolerance' => $tolerance,
            'today' => $today->toDateString(),
            'can' => ['finance' => Gate::allows('viewAny', Expense::class)],
        ]);
    }
}
