<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\MoveToTreasury;
use App\Modules\Billing\Actions\RegisterTreasuryTransfer;
use App\Modules\Billing\Actions\SaveTreasury;
use App\Modules\Billing\Actions\VoidTreasuryTransfer;
use App\Modules\Billing\Http\Requests\ExpenseRequest;
use App\Modules\Billing\Http\Requests\TreasuryRequest;
use App\Modules\Billing\Http\Requests\TreasuryTransferRequest;
use App\Modules\Billing\Http\Requests\VoidChargeRequest;
use App\Modules\Billing\Listings\TreasuryMovementsList;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Models\TreasuryTransfer;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Billing\Support\TreasuryBalances;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CJ1 (CAJ-01 … CAJ-04): las cajas del condominio, su saldo de hoy, los movimientos de cada una y los
 * traspasos. Ver: billing.view; cambiar y traspasar: billing.manage (`TreasuryPolicy`).
 */
final class TreasuryController extends Controller
{
    public function index(DescribeActiveCondominium $condominium): Response
    {
        $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
        $balances = TreasuryBalances::current($today);

        return Inertia::render('condominium/billing/treasuries/index', [
            'treasuries' => Treasuries::all()->map(fn (Treasury $treasury): array => [
                'id' => $treasury->id,
                'name' => $treasury->name,
                'kind' => $treasury->kind->value,
                'kind_label' => $treasury->kind->label(),
                'collection' => $treasury->isCollection(),
                'is_active' => $treasury->is_active,
                'opening_balance' => $treasury->opening_balance,
                'opening_on' => $treasury->opening_on?->toDateString(),
                'balance' => $balances[$treasury->id] ?? 0,
            ])->values(),
            'transfers' => TreasuryTransfer::query()->with(['from:id,name', 'to:id,name', 'voider:id,name'])
                ->orderByDesc('transferred_on')->orderByDesc('id')->limit(30)->get()
                ->map(fn (TreasuryTransfer $transfer): array => [
                    'id' => $transfer->id,
                    'from' => $transfer->from->name,
                    'to' => $transfer->to->name,
                    'amount' => $transfer->amount,
                    'transferred_on' => $transfer->transferred_on->toDateString(),
                    'reference' => $transfer->reference,
                    'notes' => $transfer->notes,
                    'has_receipt' => $transfer->receipt_path !== null,
                    'voided_at' => $transfer->voided_at?->toIso8601String(),
                    'void_reason' => $transfer->void_reason,
                    'voided_by' => $transfer->voider?->name,
                ])->values(),
            'today' => $today->toDateString(),
            'receipt_max_kb' => ExpenseRequest::RECEIPT_MAX_KB,
            'can' => ['manage' => Gate::allows('create', Treasury::class)],
        ]);
    }

    public function show(Request $request, Treasury $treasury): Response
    {
        $list = new TreasuryMovementsList($request->merge(['treasury' => $treasury->id]));

        return Inertia::render('condominium/billing/treasuries/show', [
            'treasury' => ['id' => $treasury->id, 'name' => $treasury->name, 'kind' => $treasury->kind->value, 'kind_label' => $treasury->kind->label(), 'collection' => $treasury->isCollection(),
                'is_active' => $treasury->is_active, 'opening_balance' => $treasury->opening_balance, 'opening_on' => $treasury->opening_on?->toDateString()],
            'filters' => $list->range->filters(),
            ...TreasuryBalances::ledger($treasury, $list->range->from, $list->range->to),
        ]);
    }

    public function store(TreasuryRequest $request, SaveTreasury $save): RedirectResponse
    {
        Gate::authorize('create', Treasury::class);
        $treasury = $save->handle(null, $request->treasuryData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Caja «:name» agregada.', ['name' => $treasury->name])]);

        return to_route('condominium.billing.treasuries.index');
    }

    public function update(TreasuryRequest $request, Treasury $treasury, SaveTreasury $save): RedirectResponse
    {
        $save->handle($treasury, $request->treasuryData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Caja guardada.')]);

        return back();
    }

    public function transfer(TreasuryTransferRequest $request, RegisterTreasuryTransfer $register): RedirectResponse
    {
        Gate::authorize('create', Treasury::class);
        $register->handle($request->transferData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Traspaso registrado.')]);

        return to_route('condominium.billing.treasuries.index');
    }

    public function voidTransfer(VoidChargeRequest $request, TreasuryTransfer $transfer, VoidTreasuryTransfer $void): RedirectResponse
    {
        $void->handle($transfer, $request->string('reason')->toString(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Traspaso anulado.')]);

        return to_route('condominium.billing.treasuries.index');
    }

    public function transferReceipt(TreasuryTransfer $transfer): StreamedResponse
    {
        abort_if($transfer->receipt_path === null, 404);

        $disk = Storage::disk(ReceiptFiles::DISK);
        abort_unless($disk->exists($transfer->receipt_path), 404);

        return $disk->download($transfer->receipt_path, $transfer->receipt_name ?? basename($transfer->receipt_path));
    }

    /** Cambia la caja de un abono, egreso o reintegro (`kind`: payment, expense o refund). */
    public function move(Request $request, MoveToTreasury $move): RedirectResponse
    {
        Gate::authorize('create', Treasury::class);
        $data = $request->validate([
            'kind' => ['required', 'in:payment,expense,refund'],
            'id' => ['required', 'integer'],
            'treasury_id' => ['required', 'integer'],
        ]);
        $id = (int) $data['id'];
        $movement = match ($data['kind']) {
            'payment' => Payment::query()->whereKey($id)->first(),
            'expense' => Expense::query()->whereKey($id)->first(),
            default => Refund::query()->whereKey($id)->first(),
        };

        if ($movement === null) {
            throw ValidationException::withMessages(['treasury_id' => __('No encontramos ese movimiento.')]);
        }

        $move->handle($movement, (int) $data['treasury_id']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Caja cambiada.')]);

        return back();
    }
}
