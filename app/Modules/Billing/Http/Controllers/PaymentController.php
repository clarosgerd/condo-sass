<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Http\Requests\RegisterPaymentRequest;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Support\PaymentReceipt;
use App\Modules\Billing\Support\UnitCredit;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Http\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * G1 (BIL-07): abonos de las viviendas: listado, registro con vista de lo que cubre, detalle con su
 * asignación y comprobante. G2 (BIL-09): el listado va de los últimos registrados y cada abono tiene
 * su recibo en PDF. La autorización va en cada ruta (`can:`).
 */
final class PaymentController extends Controller
{
    public function index(Request $request, DescribeUnits $describe, ListBillableUnits $units): Response
    {
        // G2: por defecto, los últimos registrados (el número de recibo crece con cada abono).
        $listing = Listing::fromRequest($request, [
            'receipt_number' => 'receipt_number',
            'paid_on' => 'paid_on',
            'amount' => 'amount',
        ], defaultSort: 'receipt_number', defaultDirection: 'desc');
        $unitId = $request->integer('unit') ?: null;
        $method = PaymentMethod::tryFrom((string) $request->query('method', ''));

        $query = Payment::query()
            ->withSum('allocations', 'amount')
            ->withSum('refunds', 'amount')
            ->when($unitId !== null, fn ($query) => $query->where('unit_id', $unitId))
            ->when($method !== null, fn ($query) => $query->where('method', $method));

        $listing->search($query, ['reference']);
        $listing->sort($query)->orderByDesc('id');

        $page = $listing->paginate($query);
        $described = $describe->handle(array_values($page->getCollection()->map(fn (Payment $payment): int => $payment->unit_id)->all()));

        return Inertia::render('condominium/billing/payments/index', [
            'payments' => $page->through(fn (Payment $payment) => [
                ...$this->present($payment, (int) $payment->getAttribute('allocations_sum_amount'), (int) $payment->getAttribute('refunds_sum_amount')),
                'unit' => $described[$payment->unit_id]['code'] ?? '—',
            ]),
            'filters' => [...$listing->filters(), 'unit' => $unitId, 'method' => $method?->value],
            'units' => $this->unitOptions($units),
            'methods' => $this->methodOptions(),
            'can' => ['create' => Gate::allows('create', Payment::class), 'manage_bank' => Gate::allows('update', BankAccount::class)],
            'pending_requests' => PaymentRequestController::pendingCount(),
        ]);
    }

    public function create(Request $request, ListBillableUnits $units, DescribeActiveCondominium $condominium): Response
    {
        $options = $this->unitOptions($units);
        $unitId = $request->integer('unidad') ?: null;
        $unitId = in_array($unitId, array_column($options, 'value'), true) ? $unitId : null;

        return Inertia::render('condominium/billing/payments/create', [
            'units' => $options,
            'methods' => $this->methodOptions(),
            'unit_id' => $unitId,
            'today' => CarbonImmutable::now($condominium->handle()['timezone'])->toDateString(),
            // Lo que el abono va a cubrir, del más antiguo al más nuevo (lo mismo que ApplyUnitCredit).
            'open_charges' => $unitId === null ? [] : array_values(Charge::query()
                ->with('account:id,code')
                ->where('unit_id', $unitId)
                ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
                ->orderBy('period')->orderBy('due_date')->orderBy('id')
                ->get()
                ->map(fn (Charge $charge) => [
                    'id' => $charge->id,
                    'account' => $charge->account->code,
                    'concept' => $charge->concept,
                    'period' => $charge->period->format('Y-m'),
                    'due_date' => $charge->due_date->toDateString(),
                    'balance' => $charge->balance(),
                ])
                ->all()),
            'credit' => $unitId === null ? 0 : UnitCredit::forUnit($unitId),
            'receipt_max_kb' => RegisterPaymentRequest::RECEIPT_MAX_KB,
        ]);
    }

    public function store(RegisterPaymentRequest $request, RegisterPayment $register): RedirectResponse
    {
        $payment = $register->handle($request->paymentData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Abono registrado.')]);

        return to_route('condominium.billing.payments.show', $payment);
    }

    public function show(Payment $payment, DescribeUnits $describe, DescribeActiveCondominium $condominium): Response
    {
        $payment->load(['allocations.charge.account:id,code', 'recorder:id,name', 'refunds.recorder:id,name']);
        $unit = $describe->handle([$payment->unit_id])[$payment->unit_id] ?? null;
        $allocated = (int) $payment->allocations->sum('amount');
        $refunded = (int) $payment->refunds->sum('amount');

        return Inertia::render('condominium/billing/payments/show', [
            'payment' => [
                ...$this->present($payment, $allocated, $refunded),
                'unit' => $unit['code'] ?? '—',
                'unit_type' => $unit['type_label'] ?? null,
                'notes' => $payment->notes,
                'receipt_name' => $payment->receipt_name,
                'recorded_by' => $payment->recorder?->name,
                'created_at' => $payment->created_at?->toIso8601String(),
            ],
            'allocations' => array_values($payment->allocations->sortBy('id')->map(fn (PaymentAllocation $allocation) => [
                'id' => $allocation->id,
                'charge_id' => $allocation->charge_id,
                'account' => $allocation->charge->account->code,
                'concept' => $allocation->charge->concept,
                'period' => $allocation->charge->period->format('Y-m'),
                'amount' => $allocation->amount,
                'charge_status' => $allocation->charge->status->value,
                'charge_status_label' => $allocation->charge->status->label(),
            ])->all()),
            'unit_credit' => UnitCredit::forUnit($payment->unit_id),
            // G4: lo que se devolvió de este abono.
            'refunds' => array_values($payment->refunds->sortBy('id')->map(fn (Refund $refund) => RefundController::present($refund))->all()),
            'methods' => $this->methodOptions(),
            'today' => CarbonImmutable::now($condominium->handle()['timezone'])->toDateString(),
            'can' => ['refund' => Gate::allows('create', Refund::class)],
            // Los del abono y los de sus reintegros (G4).
            'entries' => LedgerEntry::query()
                ->where(fn ($query) => $query
                    ->where(fn ($own) => $own->where('source_type', LedgerSource::Payment)->where('source_id', $payment->id))
                    ->orWhere(fn ($refunds) => $refunds->where('source_type', LedgerSource::Refund)->whereIn('source_id', $payment->refunds->modelKeys())))
                ->with('account:id,code')->orderBy('id')->get()->map(fn (LedgerEntry $entry) => [
                    'id' => $entry->id,
                    'account' => $entry->account->code,
                    'direction' => $entry->direction->value,
                    'direction_label' => $entry->direction->label(),
                    'amount' => $entry->amount,
                    'description' => $entry->description,
                    'occurred_at' => $entry->occurred_at->toIso8601String(),
                ]),
        ]);
    }

    /** G2: el recibo del abono en PDF, para ver e imprimir. */
    public function pdf(Payment $payment): HttpResponse
    {
        return PaymentReceipt::pdf($payment)->stream('recibo-'.$payment->receiptLabel().'.pdf');
    }

    public function receipt(Payment $payment): StreamedResponse
    {
        abort_if($payment->receipt_path === null, 404);

        $disk = Storage::disk(RegisterPayment::RECEIPTS_DISK);
        abort_unless($disk->exists($payment->receipt_path), 404);

        return $disk->download($payment->receipt_path, $payment->receipt_name ?? basename($payment->receipt_path));
    }

    /**
     * @return array{id: int, receipt_number: string, method: string, method_label: string, amount: int, allocated: int, refunded: int, unallocated: int, paid_on: string, reference: string|null, has_receipt: bool}
     */
    private function present(Payment $payment, int $allocated, int $refunded): array
    {
        return [
            'id' => $payment->id,
            'receipt_number' => $payment->receiptLabel(),
            'method' => $payment->method->value,
            'method_label' => $payment->method->label(),
            'amount' => $payment->amount,
            'allocated' => $allocated,
            'refunded' => $refunded,
            'unallocated' => $payment->amount - $allocated - $refunded,
            'paid_on' => $payment->paid_on->toDateString(),
            'reference' => $payment->reference,
            'has_receipt' => $payment->receipt_path !== null,
        ];
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function unitOptions(ListBillableUnits $units): array
    {
        return array_map(fn (array $unit) => ['value' => $unit['id'], 'label' => $unit['code']], $units->handle());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function methodOptions(): array
    {
        return array_map(fn (PaymentMethod $method) => ['value' => $method->value, 'label' => $method->label()], PaymentMethod::cases());
    }
}
