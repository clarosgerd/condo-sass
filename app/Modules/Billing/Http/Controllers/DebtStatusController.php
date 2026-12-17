<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\SaveBillingSettings;
use App\Modules\Billing\Http\Requests\DelinquencyToleranceRequest;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Support\DebtStatus;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Http\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H1 (BIL-11): estado de deudas por vivienda, hoy. Cada vivienda que recibe cargos, con sus meses en
 * mora, la deuda total y lo vencido; EN MORA si los meses superan la tolerancia del condominio. Es la
 * primera pestaña de Abonos. La autorización va en cada ruta (`can:`).
 */
final class DebtStatusController extends Controller
{
    /** Filtro de meses en mora: "3" quiere decir 3 o más. */
    private const int MONTHS_FILTER_MAX = 3;

    public function index(Request $request, ListBillableUnits $units, DescribeUnits $describe, DescribeActiveCondominium $condominium): Response
    {
        $listing = Listing::fromRequest($request, [
            'code' => 'code',
            'months' => 'months',
            'debt' => 'debt',
        ], defaultSort: 'months', defaultDirection: 'desc');

        $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
        $tolerance = BillingSettings::current()->delinquency_tolerance_months;
        $accounts = Account::query()->orderBy('code')->get(['id', 'code', 'name']);
        $accountId = $accounts->firstWhere('id', $request->integer('account'))?->id;
        $status = in_array($request->query('status'), ['in_arrears', 'current'], true) ? (string) $request->query('status') : null;
        $months = $request->query('months');
        $months = is_numeric($months) ? max(0, min(self::MONTHS_FILTER_MAX, (int) $months)) : null;

        $debts = DebtStatus::perUnit($today, $accountId);
        $billable = $units->handle();
        $described = $describe->handle(array_column($billable, 'id'));

        $rows = array_map(function (array $unit) use ($debts, $described, $tolerance): array {
            $debt = $debts[$unit['id']] ?? ['debt' => 0, 'overdue' => 0, 'months' => 0, 'oldest_period' => null];

            return [
                'unit_id' => $unit['id'],
                'code' => $unit['code'],
                'contact' => $described[$unit['id']]['billing_contact'] ?? null,
                ...$debt,
                'in_arrears' => DebtStatus::inArrears($debt['months'], $tolerance),
            ];
        }, $billable);

        // Los indicadores de arriba son de todas las viviendas (con la cuenta elegida), no de la página.
        $totals = [
            'units' => count($rows),
            'in_arrears' => count(array_filter($rows, fn (array $row) => $row['in_arrears'])),
            'debt' => array_sum(array_column($rows, 'debt')),
            'overdue' => array_sum(array_column($rows, 'overdue')),
        ];

        $search = mb_strtolower($listing->search);
        $rows = array_values(array_filter($rows, fn (array $row): bool => ($status === null || $row['in_arrears'] === ($status === 'in_arrears'))
            && ($months === null || ($months === self::MONTHS_FILTER_MAX ? $row['months'] >= $months : $row['months'] === $months))
            && ($search === '' || str_contains(mb_strtolower($row['code'].' '.($row['contact'] ?? '')), $search))));

        usort($rows, function (array $a, array $b) use ($listing): int {
            $order = match ($listing->sort) {
                'code' => strnatcasecmp($a['code'], $b['code']),
                'debt' => $a['debt'] <=> $b['debt'],
                default => [$a['months'], $a['overdue']] <=> [$b['months'], $b['overdue']],
            };

            // Siempre después por código, así el orden es estable.
            return ($listing->direction === 'desc' ? -$order : $order) ?: strnatcasecmp($a['code'], $b['code']);
        });

        return Inertia::render('condominium/billing/debts/index', [
            'rows' => $listing->paginateItems($rows, $request),
            'filters' => [...$listing->filters(), 'account' => $accountId, 'status' => $status, 'months' => $months],
            'accounts' => $accounts->map(fn (Account $account) => ['value' => $account->id, 'label' => $account->code.' · '.$account->name])->values(),
            'totals' => $totals,
            'tolerance' => $tolerance,
            'max_tolerance' => BillingSettings::MAX_TOLERANCE_MONTHS,
            'today' => $today->toDateString(),
            'pending_requests' => PaymentRequestController::pendingCount(),
            'can' => [
                'manage_bank' => Gate::allows('update', BankAccount::class),
                'update_tolerance' => Gate::allows('update', BillingSettings::class),
            ],
        ]);
    }

    public function updateTolerance(DelinquencyToleranceRequest $request, SaveBillingSettings $save): RedirectResponse
    {
        $save->handle(['delinquency_tolerance_months' => $request->integer('delinquency_tolerance_months')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tolerancia de mora guardada.')]);

        return back();
    }
}
