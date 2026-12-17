<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Http\Requests\GenerateChargesRequest;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Support\ChargePlan;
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
 * F2 (BIL-03): cargos generados por período y su generación con vista previa. La autorización va en
 * cada ruta (`can:`).
 */
final class ChargeController extends Controller
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function index(Request $request): Response
    {
        $listing = Listing::fromRequest($request, [
            'period' => 'period',
            'created_at' => 'created_at',
        ], defaultSort: 'period', defaultDirection: 'desc');
        $accountId = $request->integer('account') ?: null;

        $query = ChargeBatch::query()
            ->with(['account:id,code,name', 'generator:id,name'])
            ->when($accountId !== null, fn ($query) => $query->where('account_id', $accountId))
            ->when($listing->search !== '', fn ($query) => $query->whereHas('account', fn ($account) => $listing->search($account, ['code', 'name'])));

        $listing->sort($query)->orderByDesc('id');

        return Inertia::render('condominium/billing/charges/index', [
            'batches' => $listing->paginate($query)->through(fn (ChargeBatch $batch) => [
                'id' => $batch->id,
                'period' => $batch->period->format('Y-m'),
                'account' => ['code' => $batch->account->code, 'name' => $batch->account->name],
                'charges_count' => $batch->charges_count,
                'total' => $batch->total,
                'generated_by' => $batch->generator?->name,
                'created_at' => $batch->created_at?->toIso8601String(),
            ]),
            'filters' => [...$listing->filters(), 'account' => $accountId],
            'accounts' => $this->accountOptions(onlyActive: false),
            'can' => ['create' => Gate::allows('create', ChargeBatch::class)],
        ]);
    }

    /** Vista previa: elegir cuenta y mes muestra qué se crearía, sin crear nada. */
    public function create(Request $request, ListBillableUnits $units): Response
    {
        $currentMonth = $this->condominium->handle()['current_month'];
        $month = $this->monthFrom($request) ?? $currentMonth;
        $account = $request->integer('cuenta')
            ? Account::query()->where('type', AccountType::Income)->where('is_active', true)->find($request->integer('cuenta'))
            : null;

        $plan = $account === null ? null : ChargePlan::for($account, $month, $units->handle());

        return Inertia::render('condominium/billing/charges/create', [
            'accounts' => $this->accountOptions(onlyActive: true),
            'account_id' => $account?->id,
            'month' => $month->format('Y-m'),
            'max_month' => $currentMonth->addMonth()->format('Y-m'),
            'preview' => $plan === null ? null : [
                'concept' => $plan->concept(),
                'due_date' => $plan->account->dueDateFor($plan->period)->toDateString(),
                'rate' => $plan->rate === null ? null : [
                    'effective_from' => $plan->rate->effective_from->format('Y-m'),
                    'method_label' => $plan->rate->method->label(),
                ],
                'rows' => array_map(fn (array $row) => [
                    'id' => $row['id'],
                    'code' => $row['code'],
                    'type_label' => $row['type_label'],
                    'amount' => $row['amount'],
                    'override' => $row['override'] !== null,
                    'status' => $row['status'],
                ], $plan->rows),
                'totals' => $plan->totals(),
            ],
        ]);
    }

    public function store(GenerateChargesRequest $request, GenerateCharges $generate): RedirectResponse
    {
        $batch = $generate->handle($request->account(), $request->period(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(
            '{1} Se generó 1 cargo de :code :month.|[2,*] Se generaron :count cargos de :code :month.',
            $batch->charges_count,
            ['count' => $batch->charges_count, 'code' => $batch->account->code, 'month' => $batch->period->format('m/Y')],
        )]);

        return to_route('condominium.billing.charges.batches.show', $batch);
    }

    public function show(ChargeBatch $batch, DescribeUnits $units): Response
    {
        $batch->load(['account:id,code,name', 'generator:id,name']);
        $charges = $batch->charges()->get();
        $described = $units->handle(array_values($charges->map(fn (Charge $charge): int => $charge->unit_id)->all()));

        $rows = $charges->map(fn (Charge $charge) => [
            'id' => $charge->id,
            'unit' => $described[$charge->unit_id]['code'] ?? '—',
            'unit_type' => $described[$charge->unit_id]['type_label'] ?? null,
            'concept' => $charge->concept,
            'amount' => $charge->amount,
            'due_date' => $charge->due_date->toDateString(),
            'status' => $charge->status->value,
            'status_label' => $charge->status->label(),
        ])->sortBy('unit', SORT_NATURAL)->values();

        return Inertia::render('condominium/billing/charges/batch', [
            'batch' => [
                'id' => $batch->id,
                'period' => $batch->period->format('Y-m'),
                'account' => ['code' => $batch->account->code, 'name' => $batch->account->name],
                'charges_count' => $batch->charges_count,
                'total' => $batch->total,
                'generated_by' => $batch->generator?->name,
                'created_at' => $batch->created_at?->toIso8601String(),
            ],
            'charges' => $rows,
        ]);
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function accountOptions(bool $onlyActive): array
    {
        return array_values(Account::query()
            ->where('type', AccountType::Income)
            ->when($onlyActive, fn ($query) => $query->where('is_active', true))
            ->orderByDesc('is_system')->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Account $account) => ['value' => $account->id, 'label' => $account->code.' · '.$account->name])
            ->all());
    }

    private function monthFrom(Request $request): ?CarbonImmutable
    {
        $month = $request->query('mes');

        if (! is_string($month) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return null;
        }

        return CarbonImmutable::parse($month.'-01');
    }
}
