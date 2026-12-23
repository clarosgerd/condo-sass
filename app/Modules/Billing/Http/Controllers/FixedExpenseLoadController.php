<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ConfirmFixedExpenses;
use App\Modules\Billing\Http\Requests\ConfirmFixedExpensesRequest;
use App\Modules\Billing\Support\FixedExpenses;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * EG2 (EGR-04): carga de los gastos fijos de un mes. Propone uno por gasto fijo activo, con su monto
 * y su fecha; la administración ajusta lo que cambió, desmarca lo que no corresponde y confirma.
 * Los que ya se cargaron ese mes aparecen con su egreso y no se vuelven a cargar.
 */
final class FixedExpenseLoadController extends Controller
{
    public function show(Request $request, DescribeActiveCondominium $condominium): Response
    {
        $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
        $period = $request->string('period')->toString();
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1
            ? (CarbonImmutable::createFromFormat('!Y-m', $period) ?: $today->startOfMonth())
            : $today->startOfMonth();

        if ($month->greaterThan($today->startOfMonth())) {
            $month = $today->startOfMonth();
        }

        return Inertia::render('condominium/billing/expenses/fixed/load', [
            'period' => $month->format('Y-m'),
            'current_period' => $today->format('Y-m'),
            'today' => $today->toDateString(),
            'proposals' => FixedExpenses::proposals($month, $today),
        ]);
    }

    public function store(ConfirmFixedExpensesRequest $request, ConfirmFixedExpenses $confirm): RedirectResponse
    {
        $month = $request->month();
        $expenses = $confirm->handle($month, $request->items(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(
            '{1} Se cargó 1 gasto fijo.|[2,*] Se cargaron :count gastos fijos.',
            count($expenses),
        )]);

        return to_route('condominium.billing.fixed-expenses.load', ['period' => $month->format('Y-m')]);
    }
}
