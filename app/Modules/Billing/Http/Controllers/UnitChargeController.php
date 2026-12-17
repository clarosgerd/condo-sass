<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\VoidCharge;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Http\Requests\ChargeRequest;
use App\Modules\Billing\Http\Requests\VoidChargeRequest;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Support\IncomeAccountOptions;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * F3 (BIL-04): todos los cargos por unidad (periódicos e individuales), el alta de un cargo
 * individual y la anulación. La autorización va en cada ruta (`can:`).
 */
final class UnitChargeController extends Controller
{
    public function index(Request $request, DescribeUnits $describe, ListBillableUnits $units): Response
    {
        $listing = Listing::fromRequest($request, [
            'period' => 'period',
            'due_date' => 'due_date',
            'amount' => 'amount',
        ], defaultSort: 'period', defaultDirection: 'desc');
        $accountId = $request->integer('account') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $status = ChargeStatus::tryFrom((string) $request->query('status', ''));

        $query = Charge::query()
            ->with('account:id,code')
            ->when($accountId !== null, fn ($query) => $query->where('account_id', $accountId))
            ->when($unitId !== null, fn ($query) => $query->where('unit_id', $unitId))
            ->when($status !== null, fn ($query) => $query->where('status', $status));

        $listing->search($query, ['concept']);
        $listing->sort($query)->orderByDesc('id');

        $page = $listing->paginate($query);
        $described = $describe->handle(array_values($page->getCollection()->map(fn (Charge $charge): int => $charge->unit_id)->all()));

        return Inertia::render('condominium/billing/charges/list', [
            'charges' => $page->through(fn (Charge $charge) => [
                ...$this->present($charge),
                'unit' => $described[$charge->unit_id]['code'] ?? '—',
            ]),
            'filters' => [...$listing->filters(), 'account' => $accountId, 'unit' => $unitId, 'status' => $status?->value],
            'accounts' => IncomeAccountOptions::get(onlyActive: false),
            'units' => array_map(fn (array $unit) => ['value' => $unit['id'], 'label' => $unit['code']], $units->handle()),
            'statuses' => array_map(fn (ChargeStatus $status) => ['value' => $status->value, 'label' => $status->label()], ChargeStatus::cases()),
            'can' => ['create' => Gate::allows('create', Charge::class)],
        ]);
    }

    public function create(Request $request, ListBillableUnits $units, DescribeActiveCondominium $condominium): Response
    {
        return Inertia::render('condominium/billing/charges/create-individual', [
            'accounts' => IncomeAccountOptions::get(onlyActive: true),
            'units' => array_map(fn (array $unit) => ['value' => $unit['id'], 'label' => $unit['code'].' · '.$unit['type_label']], $units->handle()),
            'unit_id' => $request->integer('unit') ?: null,
            'month' => $condominium->handle()['current_month']->format('Y-m'),
        ]);
    }

    public function store(ChargeRequest $request, CreateCharge $create): RedirectResponse
    {
        $account = $request->account();
        $charge = $create->handle($account, $request->chargeData($account));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cargo creado: :concept.', ['concept' => $charge->concept])]);

        return to_route('condominium.billing.charges.show', $charge);
    }

    public function show(Charge $charge, DescribeUnits $describe): Response
    {
        $charge->load(['account:id,code,name', 'batch', 'voider:id,name']);
        $unit = $describe->handle([$charge->unit_id])[$charge->unit_id] ?? null;

        return Inertia::render('condominium/billing/charges/show', [
            'charge' => [
                ...$this->present($charge),
                'unit' => $unit['code'] ?? '—',
                'unit_type' => $unit['type_label'] ?? null,
                'account_name' => $charge->account->name,
                'batch_id' => $charge->charge_batch_id,
                'created_at' => $charge->created_at?->toIso8601String(),
                'voided_at' => $charge->voided_at?->toIso8601String(),
                'voided_by' => $charge->voider?->name,
                'void_reason' => $charge->void_reason,
                'paid_amount' => $charge->paid_amount,
            ],
            // G1: los abonos que lo cubrieron.
            'payments' => PaymentAllocation::query()->where('charge_id', $charge->id)->with('payment')->orderBy('id')->get()
                ->map(fn (PaymentAllocation $allocation) => [
                    'id' => $allocation->id,
                    'payment_id' => $allocation->payment_id,
                    'paid_on' => $allocation->payment->paid_on->toDateString(),
                    'method_label' => $allocation->payment->method->label(),
                    'amount' => $allocation->amount,
                ]),
            'entries' => $charge->ledgerEntries()->orderBy('id')->get()->map(fn (LedgerEntry $entry) => [
                'id' => $entry->id,
                'direction' => $entry->direction->value,
                'direction_label' => $entry->direction->label(),
                'amount' => $entry->amount,
                'description' => $entry->description,
                'is_reversal' => $entry->reversal_of !== null,
                'occurred_at' => $entry->occurred_at->toIso8601String(),
            ]),
            'can' => ['void' => Gate::allows('void', $charge)],
        ]);
    }

    public function void(VoidChargeRequest $request, Charge $charge, VoidCharge $void): RedirectResponse
    {
        $void->handle($charge, $request->string('reason')->toString(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cargo anulado: su asiento se revirtió en el libro.')]);

        return to_route('condominium.billing.charges.show', $charge);
    }

    /**
     * @return array{id: int, account: string, concept: string, period: string, amount: int, due_date: string, status: string, status_label: string, individual: bool}
     */
    private function present(Charge $charge): array
    {
        return [
            'id' => $charge->id,
            'account' => $charge->account->code,
            'concept' => $charge->concept,
            'period' => $charge->period->format('Y-m'),
            'amount' => $charge->amount,
            'due_date' => $charge->due_date->toDateString(),
            'status' => $charge->status->value,
            'status_label' => $charge->status->label(),
            'individual' => $charge->isIndividual(),
        ];
    }
}
