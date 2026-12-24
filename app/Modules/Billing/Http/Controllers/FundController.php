<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ChangeExpenseFund;
use App\Modules\Billing\Actions\RegisterFundTransfer;
use App\Modules\Billing\Actions\SaveFund;
use App\Modules\Billing\Actions\VoidFundTransfer;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Http\Requests\FundRequest;
use App\Modules\Billing\Http\Requests\FundTransferRequest;
use App\Modules\Billing\Http\Requests\VoidChargeRequest;
use App\Modules\Billing\Listings\FundMovementsList;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\FundAccount;
use App\Modules\Billing\Models\FundTransfer;
use App\Modules\Billing\Support\FundBalances;
use App\Modules\Billing\Support\Funds;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * FO1 (FON-01 … FON-05): los fondos del condominio, su saldo de hoy, el saldo libre, los movimientos
 * de cada uno y lo que se aparta o vuelve. Ver: billing.view; cambiar: billing.manage (`FundPolicy`).
 */
final class FundController extends Controller
{
    public function index(DescribeActiveCondominium $condominium): Response
    {
        $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
        $balances = FundBalances::current($today);
        $funds = Fund::query()->with(['accounts' => fn ($query) => $query->whereNull('until')->with('account:id,code,name')])
            ->orderByDesc('is_active')->orderBy('name')->get();
        $total = array_sum($balances);
        $balance = Funds::condominiumBalance($today);

        return Inertia::render('condominium/billing/funds/index', [
            'funds' => $funds->map(fn (Fund $fund): array => [
                'id' => $fund->id,
                'name' => $fund->name,
                'description' => $fund->description,
                'target' => $fund->target,
                'opening_balance' => $fund->opening_balance,
                'starts_on' => $fund->starts_on->toDateString(),
                'is_active' => $fund->is_active,
                'balance' => $balances[$fund->id] ?? 0,
                'accounts' => $fund->accounts->map(fn (FundAccount $link): array => [
                    'id' => $link->account_id, 'label' => $link->account->code.' · '.$link->account->name,
                ])->values(),
            ])->values(),
            'summary' => ['condominium' => $balance, 'funds' => $total, 'free' => $balance - $total],
            // Las cuentas de ingreso que pueden alimentar un fondo, y a cuál alimentan hoy.
            'accounts' => Account::query()->where('type', AccountType::Income)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])
                ->map(fn (Account $account): array => [
                    'id' => $account->id,
                    'label' => $account->code.' · '.$account->name,
                    'fund_id' => $funds->first(fn (Fund $fund): bool => $fund->accounts->contains('account_id', $account->id))?->id,
                ])->values(),
            'transfers' => FundTransfer::query()->with(['fund:id,name', 'recorder:id,name', 'voider:id,name'])
                ->orderByDesc('transferred_on')->orderByDesc('id')->limit(30)->get()
                ->map(fn (FundTransfer $transfer): array => [
                    'id' => $transfer->id,
                    'fund' => $transfer->fund->name,
                    'direction' => $transfer->direction,
                    'amount' => $transfer->amount,
                    'transferred_on' => $transfer->transferred_on->toDateString(),
                    'reason' => $transfer->reason,
                    'recorded_by' => $transfer->recorder?->name,
                    'voided_at' => $transfer->voided_at?->toIso8601String(),
                    'void_reason' => $transfer->void_reason,
                    'voided_by' => $transfer->voider?->name,
                ])->values(),
            'today' => $today->toDateString(),
            'can' => ['manage' => Gate::allows('create', Fund::class)],
        ]);
    }

    public function show(Request $request, Fund $fund): Response
    {
        $list = new FundMovementsList($request->merge(['fund' => $fund->id]));

        return Inertia::render('condominium/billing/funds/show', [
            'fund' => ['id' => $fund->id, 'name' => $fund->name, 'description' => $fund->description, 'target' => $fund->target,
                'is_active' => $fund->is_active, 'opening_balance' => $fund->opening_balance, 'starts_on' => $fund->starts_on->toDateString()],
            'filters' => $list->range->filters(),
            ...FundBalances::ledger($fund, $list->range->from, $list->range->to),
        ]);
    }

    public function store(FundRequest $request, SaveFund $save): RedirectResponse
    {
        Gate::authorize('create', Fund::class);
        $fund = $save->handle(null, $request->fundData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fondo «:name» creado.', ['name' => $fund->name])]);

        return to_route('condominium.billing.funds.index');
    }

    public function update(FundRequest $request, Fund $fund, SaveFund $save): RedirectResponse
    {
        $save->handle($fund, $request->fundData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fondo guardado.')]);

        return back();
    }

    public function transfer(FundTransferRequest $request, RegisterFundTransfer $register): RedirectResponse
    {
        Gate::authorize('create', Fund::class);
        $register->handle($request->transferData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Movimiento registrado.')]);

        return to_route('condominium.billing.funds.index');
    }

    public function voidTransfer(VoidChargeRequest $request, FundTransfer $transfer, VoidFundTransfer $void): RedirectResponse
    {
        $void->handle($transfer, $request->string('reason')->toString(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Movimiento anulado.')]);

        return to_route('condominium.billing.funds.index');
    }

    /** Cambia el fondo con el que se pagó un egreso, o lo saca. */
    public function expense(Request $request, Expense $expense, ChangeExpenseFund $change): RedirectResponse
    {
        Gate::authorize('create', Fund::class);
        $data = $request->validate(['fund_id' => ['nullable', 'integer']]);
        $change->handle($expense, isset($data['fund_id']) ? (int) $data['fund_id'] : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fondo del egreso cambiado.')]);

        return back();
    }
}
