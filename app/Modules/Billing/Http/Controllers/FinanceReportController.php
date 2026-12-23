<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Listings\AccountBookList;
use App\Modules\Billing\Listings\IncomeAndExpensesList;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Support\ExpenseBreakdown;
use App\Modules\Billing\Support\IncomeAndExpenses;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Reports\ReportRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RE3: reportes financieros con los egresos, para la administración, el directorio y el
 * contador. La autorización va en cada ruta (`can:`).
 *
 * - Ingresos y egresos (REP-08): el año mes a mes, por cuenta, comparado con el anterior.
 * - Gastos (REP-08): por proveedor y por cuenta en un rango; de ahí sale el libro de compras.
 * - Libro por cuenta (REP-09): los cobros aplicados y los egresos de cada cuenta.
 */
final class FinanceReportController extends Controller
{
    public function incomeExpenses(Request $request, DescribeActiveCondominium $condominium): Response
    {
        $year = IncomeAndExpensesList::year($request);

        return Inertia::render('condominium/billing/reports/income-expenses', [
            'year' => $year,
            'current_year' => $condominium->handle()['current_month']->year,
            ...IncomeAndExpenses::year($year),
        ]);
    }

    public function expenses(Request $request): Response
    {
        $range = ReportRange::fromRequest($request, app(DescribeActiveCondominium::class)->handle()['current_month']);
        $suppliers = ExpenseBreakdown::bySupplier($range);

        return Inertia::render('condominium/billing/reports/expenses', [
            'filters' => $range->filters(),
            'suppliers' => $suppliers,
            'accounts' => ExpenseBreakdown::byAccount($range),
            'totals' => ['count' => array_sum(array_column($suppliers, 'count')), 'amount' => array_sum(array_column($suppliers, 'amount'))],
        ]);
    }

    public function accountBook(Request $request): Response
    {
        $list = new AccountBookList($request);

        return Inertia::render('condominium/billing/reports/account-book', [
            'rows' => $list->listing->paginateItems($list->rows(), $request),
            'totals' => $list->totals(),
            'filters' => $list->filters(),
            'accounts' => Account::query()->orderBy('code')->get(['id', 'code', 'name'])
                ->map(fn (Account $account) => ['value' => $account->id, 'label' => $account->code.' · '.$account->name])->values(),
        ]);
    }
}
