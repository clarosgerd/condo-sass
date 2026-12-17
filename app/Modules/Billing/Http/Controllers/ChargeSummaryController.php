<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Support\ChargeSummary;
use App\Modules\Billing\Support\IncomeAccountOptions;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Http\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * F5 (BIL-06): resumen de cargos por período y cuenta y su detalle por vivienda. La autorización va
 * en cada ruta (`can:`).
 */
final class ChargeSummaryController extends Controller
{
    /** Clave pública → alias de la consulta del resumen. */
    private const array SORTABLE = [
        'period' => 'u.period',
        'total' => 'total',
        'collected' => 'collected',
        'balance' => 'balance',
        'units_unpaid' => 'units_unpaid',
        'recovered' => 'recovered',
    ];

    public function index(Request $request): Response
    {
        $listing = Listing::fromRequest($request, self::SORTABLE, defaultSort: 'period', defaultDirection: 'desc');
        $year = $request->integer('year') ?: null;
        $month = $request->integer('month');
        $month = $month >= 1 && $month <= 12 ? $month : null;
        $accountId = $request->integer('account') ?: null;

        $query = ChargeSummary::query($year, $month, $accountId);

        if ($listing->search !== '') {
            $like = '%'.addcslashes($listing->search, '\\%_').'%';
            $query->where(fn ($where) => $where->whereLike('accounts.code', $like)->orWhereLike('accounts.name', $like));
        }

        $query->orderBy(self::SORTABLE[$listing->sort ?? 'period'], $listing->direction)
            ->orderBy('accounts.code');

        /** @var LengthAwarePaginator<int, object{period: string, account_id: int, account_code: string, account_name: string, units_up_to_date: int, units_unpaid: int, total: int|string, collected: int|string, balance: int|string, recovered: int|string}> $page */
        $page = $query->paginate($listing->perPage)->withQueryString();

        return Inertia::render('condominium/billing/charges/summary', [
            'rows' => $page->through(fn (object $row) => [
                'key' => $row->account_id.'-'.substr($row->period, 0, 7),
                'period' => substr($row->period, 0, 7),
                'account_id' => (int) $row->account_id,
                'account' => $row->account_code.' · '.$row->account_name,
                'units_up_to_date' => (int) $row->units_up_to_date,
                'units_unpaid' => (int) $row->units_unpaid,
                'total' => (int) $row->total,
                'collected' => (int) $row->collected,
                'balance' => (int) $row->balance,
                'recovered' => (int) $row->recovered,
            ]),
            'filters' => [...$listing->filters(), 'year' => $year, 'month' => $month, 'account' => $accountId],
            'years' => ChargeSummary::years(),
            'accounts' => IncomeAccountOptions::get(onlyActive: false),
        ]);
    }

    public function show(Account $account, string $period, DescribeUnits $describe): Response
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $period);
        abort_if($month === null || $month->format('Y-m') !== $period, 404);

        $units = ChargeSummary::perUnit(accountId: $account->id)
            ->where('charges.period', $month->toDateString())
            ->get();
        $described = $describe->handle(array_values($units->map(fn (Charge $row): int => $row->unit_id)->all()));

        $rows = array_values($units->map(function (Charge $row) use ($described): array {
            $total = (int) $row->getAttribute('total');
            $collected = (int) $row->getAttribute('collected');

            return [
                'recovered' => (int) $row->getAttribute('recovered'),
                'unit_id' => $row->unit_id,
                'unit' => $described[$row->unit_id]['code'] ?? '—',
                'unit_type' => $described[$row->unit_id]['type_label'] ?? null,
                'charges_count' => (int) $row->getAttribute('charges_count'),
                'total' => $total,
                'collected' => $collected,
                'balance' => $total - $collected,
                'up_to_date' => $collected >= $total,
            ];
        })->sort(fn (array $a, array $b): int => strnatcasecmp($a['unit'], $b['unit']))->all());

        return Inertia::render('condominium/billing/charges/summary-show', [
            'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name],
            'period' => $period,
            'totals' => ChargeSummary::totals($account->id, $month),
            'units' => $rows,
        ]);
    }
}
