<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Listings\DebtAgingList;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Support\DebtStatus;
use App\Modules\Billing\Support\MonthlyCollection;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RE2: reportes de cobranza para la administración y el directorio. La autorización va en cada
 * ruta (`can:`).
 *
 * - Antigüedad de la deuda (REP-03): la deuda de hoy por vivienda y por tramo.
 * - Cobranza del mes (REP-04): los cargos del mes por cuenta y lo cobrado en el mes por medio.
 */
final class ReportController extends Controller
{
    public function aging(Request $request): Response
    {
        $list = new DebtAgingList($request);

        return Inertia::render('condominium/billing/reports/aging', [
            'rows' => $list->listing->paginateItems($list->rows(), $request),
            'totals' => $list->totals(),
            'buckets' => collect(DebtStatus::bucketLabels())->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
            'older_than' => collect(DebtAgingList::olderThanLabels())->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])->values(),
            'filters' => $list->filters(),
            'accounts' => $list->accounts->map(fn (Account $account) => ['value' => $account->id, 'label' => $account->code.' · '.$account->name])->values(),
            'today' => $list->today->toDateString(),
        ]);
    }

    public function collection(Request $request, DescribeActiveCondominium $condominium): Response
    {
        $month = MonthlyCollection::month($request);
        $accounts = MonthlyCollection::byAccount($month);
        $income = array_values(array_filter($accounts, fn (array $row): bool => ! $row['custody']));
        $issued = array_sum(array_column($income, 'issued'));
        $collected = array_sum(array_column($income, 'collected'));
        $methods = MonthlyCollection::byMethod($month);

        return Inertia::render('condominium/billing/reports/collection', [
            'period' => $month->format('Y-m'),
            'current_period' => $condominium->handle()['current_month']->format('Y-m'),
            'accounts' => $income,
            'custody' => array_values(array_filter($accounts, fn (array $row): bool => $row['custody'])),
            'account_totals' => [
                'issued' => $issued,
                'collected' => $collected,
                'pending' => $issued - $collected,
                'rate' => MonthlyCollection::rate($collected, $issued),
            ],
            'methods' => $methods,
            'method_totals' => [
                'payments' => array_sum(array_column($methods, 'payments')),
                'received' => array_sum(array_column($methods, 'received')),
                'refunded' => array_sum(array_column($methods, 'refunded')),
                'net' => array_sum(array_column($methods, 'net')),
            ],
        ]);
    }
}
