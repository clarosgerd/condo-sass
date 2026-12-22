<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ApplyReviewedPayment;
use App\Modules\Billing\Actions\ConfirmQrRefund;
use App\Modules\Billing\Actions\ReturnReviewedPayment;
use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Http\Requests\ApplyQrPaymentRequest;
use App\Modules\Billing\Http\Requests\ConfirmQrRefundRequest;
use App\Modules\Billing\Http\Requests\RejectPaymentRequestRequest;
use App\Modules\Billing\Listings\QrDailyReport;
use App\Modules\Billing\Listings\QrPaymentList;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Support\UnitCredit;
use App\Modules\Payments\Actions\FindPaymentAccount;
use App\Modules\Payments\Actions\QueryIntents;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * W2 y W3 (PAY-05, PAY-07): los pagos por QR para la administración. Resuelve los que no se registraron
 * solos y compara por día lo que entró con el extracto del banco.
 */
final class QrReviewController extends Controller
{
    public function index(Request $request, DescribeUnits $describe): Response
    {
        $list = new QrPaymentList($request);
        $page = $list->listing->paginate($list->query());
        $units = $describe->handle(array_values(array_unique($page->getCollection()->map(fn (PaymentIntent $intent): int => (int) $intent->subject['unit_id'])->all())));

        return Inertia::render('condominium/billing/qr-payments/index', [
            'payments' => $page->through(fn (PaymentIntent $intent): array => self::present($intent, $units[(int) $intent->subject['unit_id']]['code'] ?? '—')),
            'filters' => $list->filters(),
            'statuses' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(QrPaymentList::statuses()), QrPaymentList::statuses()),
            ...self::tabs(),
        ]);
    }

    public function report(Request $request): Response
    {
        $report = new QrDailyReport($request);

        return Inertia::render('condominium/billing/qr-payments/report', [
            'rows' => $report->rows(),
            'filters' => $report->filters(),
        ]);
    }

    public function show(PaymentIntent $intent, DescribeUnits $describe, ListBillableUnits $billable, DescribeActiveCondominium $condominium): Response
    {
        abort_if($intent->purpose !== StartQrPayment::PURPOSE, 404);
        $intent->load(['creator:id,name,email', 'resolver:id,name']);
        $unitId = (int) $intent->subject['unit_id'];
        $payment = Payment::query()->where('payment_intent_id', $intent->id)->first();
        $units = $billable->handle();

        return Inertia::render('condominium/billing/qr-payments/show', [
            'payment' => [
                ...self::present($intent, $describe->handle([$unitId])[$unitId]['code'] ?? '—'),
                'resident_email' => $intent->creator?->email,
                'resolved_by' => $intent->resolver?->name,
                'resolved_at' => $intent->resolved_at?->toIso8601String(),
                'resolution_note' => $intent->resolution_note,
                'refunded_on' => $intent->refunded_on?->toDateString(),
                'refund_reference' => $intent->refund_reference,
                'payment_id' => $payment?->id,
                'receipt_number' => $payment?->receiptLabel(),
            ],
            // Para decidir: lo que la unidad debe hoy y lo que tiene a favor.
            'unit_debt' => (int) Charge::query()
                ->where('unit_id', $unitId)
                ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
                ->sum(DB::raw('amount - paid_amount')),
            'unit_credit' => UnitCredit::forUnit($unitId),
            // Si la unidad ya no recibe cargos, hay que elegir otra.
            'unit_id' => in_array($unitId, array_column($units, 'id'), true) ? $unitId : null,
            'units' => array_map(fn (array $unit): array => ['value' => $unit['id'], 'label' => $unit['code']], $units),
            'today' => CarbonImmutable::now($condominium->handle()['timezone'])->toDateString(),
            'can' => ['resolve' => Gate::allows('resolve', $intent)],
        ]);
    }

    public function apply(PaymentIntent $intent, ApplyQrPaymentRequest $request, ApplyReviewedPayment $apply): RedirectResponse
    {
        $apply->handle($intent->id, $request->integer('unit_id'), (int) $request->user()?->id);

        return $this->done($intent, __('Pago aplicado: se registró el abono y le avisamos al residente.'));
    }

    public function refund(PaymentIntent $intent, RejectPaymentRequestRequest $request, ReturnReviewedPayment $return): RedirectResponse
    {
        $return->handle($intent->id, $request->string('reason')->toString(), (int) $request->user()?->id);

        return $this->done($intent, __('Marcado para devolver. Cuando hagas la devolución, confirmala acá.'));
    }

    public function refunded(PaymentIntent $intent, ConfirmQrRefundRequest $request, ConfirmQrRefund $confirm): RedirectResponse
    {
        $reference = $request->input('reference');
        $confirm->handle($intent->id, CarbonImmutable::parse($request->string('refunded_on')->toString()), is_string($reference) ? $reference : null, (int) $request->user()?->id);

        return $this->done($intent, __('Devolución registrada: le avisamos al residente.'));
    }

    /**
     * Lo que pide `PaymentsTabs` en las pantallas de Abonos. `qr_review` es null si el condominio no usa
     * el cobro por QR: la pestaña no aparece.
     *
     * @return array{pending_requests: int, qr_review: int|null, can: array{manage_bank: bool}}
     */
    public static function tabs(): array
    {
        return [
            'pending_requests' => PaymentRequestController::pendingCount(),
            'qr_review' => self::reviewCount(),
            'can' => ['manage_bank' => Gate::allows('update', BankAccount::class)],
        ];
    }

    public static function reviewCount(): ?int
    {
        $uses = app(FindPaymentAccount::class)->handle() !== null
            || app(QueryIntents::class)->handle(StartQrPayment::PURPOSE)->exists();

        return $uses ? QrPaymentList::reviewCount() : null;
    }

    private function done(PaymentIntent $intent, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('condominium.billing.qr-payments.show', $intent->id);
    }

    /**
     * @return array{id: int, unit: string, resident: string|null, reference: string, amount: int, paid_amount: int|null, created_at: string|null, paid_at: string|null, status: string, status_label: string, review_label: string|null, needs_review: bool, to_refund: bool}
     */
    private static function present(PaymentIntent $intent, string $unit): array
    {
        return [
            'id' => $intent->id,
            'unit' => $unit,
            'resident' => $intent->creator?->name,
            'reference' => $intent->reference,
            'amount' => $intent->amount,
            'paid_amount' => $intent->paid_amount,
            'created_at' => $intent->created_at?->toIso8601String(),
            'paid_at' => $intent->paid_at?->toIso8601String(),
            'status' => $intent->status->value,
            'status_label' => $intent->displayLabel(),
            'review_label' => $intent->review_reason?->label(),
            'needs_review' => $intent->needsReview(),
            'to_refund' => $intent->resolution === Resolution::Refund,
        ];
    }
}
