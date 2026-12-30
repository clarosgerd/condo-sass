<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Billing\Actions\SubmitPaymentRequest;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Http\Requests\PaymentRequestSubmission;
use App\Modules\Billing\Http\Requests\RegisterPaymentRequest;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Support\CollectionQr;
use App\Modules\Billing\Support\PaymentReceipt;
use App\Modules\Billing\Support\ResidentPortal;
use App\Modules\Payments\Actions\FindPaymentAccount;
use App\Modules\Payments\Actions\ListOwnIntents;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * G3 (BIL-08): "Mis pagos" del residente. Ve la cuenta del condominio, avisa que pagó una de sus
 * unidades con el comprobante y sigue el estado de lo que mandó. Solo ve sus propias solicitudes.
 *
 * I1: también ve sus unidades con la deuda de hoy (y su estado de cuenta) y los abonos registrados
 * a sus unidades, con el recibo.
 */
final class MyPaymentsController extends Controller
{
    /** Cuántos abonos recientes se muestran (el resto, en el estado de cuenta). */
    private const int RECENT_PAYMENTS = 10;

    public function index(Request $request, ListResidentUnits $units, DescribeUnits $describe, DescribeActiveCondominium $condominium, ResidentPortal $portal, CollectionQr $qr, FindPaymentAccount $accounts, ListOwnIntents $intents): Response
    {
        $account = BankAccount::query()->first();
        // W1: con pago automático no se muestra el QR propio: dos QR en la misma pantalla confunden.
        $automatic = $accounts->handle() !== null;
        $usable = $automatic ? null : $qr->usable();
        $userId = (int) $request->user()?->id;
        $resident = $units->handle($userId);
        $mine = $portal->units($userId);
        $codes = array_column($mine, 'code', 'id');

        $requests = PaymentRequest::query()
            ->with('payment')
            ->where('submitted_by', $userId)
            ->latest()->latest('id')
            ->paginate(20)
            ->withQueryString();
        // Con DescribeUnits y no con sus unidades de hoy: una que ya no es suya sigue con su código.
        $described = $describe->handle(array_values(array_unique($requests->getCollection()->map(fn (PaymentRequest $item): int => $item->unit_id)->all())));

        return Inertia::render('condominium/billing/my-payments/index', [
            'bank_account' => $account?->present(),
            'qr' => $usable === null ? null : [
                'url' => route('condominium.billing.my-payments.qr', ['v' => $usable->updated_at?->getTimestamp()]),
                'expires_on' => $usable->qr_expires_on?->toDateString(),
            ],
            'automatic_qr' => $automatic,
            'intents' => $intents->handle($userId, StartQrPayment::PURPOSE),
            'my_units' => $mine,
            'payments' => ResidentPortal::payments(array_column($mine, 'id'))
                ->limit(self::RECENT_PAYMENTS)
                ->get()
                ->map(fn (Payment $payment) => [
                    'id' => $payment->id,
                    'receipt_number' => $payment->receiptLabel(),
                    'unit' => $codes[$payment->unit_id] ?? '—',
                    'paid_on' => $payment->paid_on->toDateString(),
                    'method_label' => $payment->method->label(),
                    'amount' => $payment->amount,
                ])->values(),
            // SP5: sus consumos (lecturas de luz, agua, gas u otro).
            'readings' => array_map(fn (array $reading): array => [...$reading, 'unit' => $codes[$reading['unit_id']] ?? '—', 'measure' => $reading['unit']], ResidentPortal::readings(array_column($mine, 'id'))),
            'units' => array_map(fn (array $unit) => ['value' => $unit['id'], 'label' => $unit['code'].' · '.$unit['type_label']], $resident),
            'methods' => array_map(fn (PaymentMethod $method) => ['value' => $method->value, 'label' => $method->label()], array_values(array_filter(
                PaymentMethod::remote(),
                // Un QR vencido se sigue ofreciendo: pudieron pagar con él antes de que venciera.
                fn (PaymentMethod $method): bool => $method !== PaymentMethod::Qr || $account?->qr_path !== null,
            ))),
            'today' => CarbonImmutable::now($condominium->handle()['timezone'])->toDateString(),
            'receipt_max_kb' => RegisterPaymentRequest::RECEIPT_MAX_KB,
            'requests' => $requests->through(fn (PaymentRequest $item) => [
                ...PaymentRequestController::present($item),
                'unit' => $described[$item->unit_id]['code'] ?? '—',
                'receipt_name' => $item->receipt_name,
                'rejection_reason' => $item->rejection_reason,
                'reviewed_at' => $item->reviewed_at?->toIso8601String(),
                'receipt_number' => $item->payment?->receiptLabel(),
            ]),
        ]);
    }

    public function store(PaymentRequestSubmission $request, SubmitPaymentRequest $submit): RedirectResponse
    {
        $submit->handle((int) $request->user()?->id, $request->submissionData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Listo: la administración va a revisar tu pago y te avisamos por correo.')]);

        return to_route('condominium.billing.my-payments.index');
    }

    /** Bloque U: el QR propio del condominio, si no venció. */
    public function qr(CollectionQr $qr): StreamedResponse
    {
        return CollectionQr::stream($qr->usable());
    }

    public function receipt(PaymentRequest $paymentRequest): StreamedResponse
    {
        return PaymentRequestController::download($paymentRequest);
    }

    /** I1: el recibo de un abono de una de sus unidades. */
    public function paymentPdf(Payment $payment): HttpResponse
    {
        return PaymentReceipt::pdf($payment)->stream('recibo-'.$payment->receiptLabel().'.pdf');
    }

    /** El recibo del abono que se creó al aprobar la solicitud. */
    public function pdf(PaymentRequest $paymentRequest): HttpResponse
    {
        $payment = $paymentRequest->payment;
        abort_if($payment === null, 404);

        return PaymentReceipt::pdf($payment)->stream('recibo-'.$payment->receiptLabel().'.pdf');
    }
}
