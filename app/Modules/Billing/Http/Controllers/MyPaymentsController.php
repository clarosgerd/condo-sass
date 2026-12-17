<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\SubmitPaymentRequest;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Http\Requests\PaymentRequestSubmission;
use App\Modules\Billing\Http\Requests\RegisterPaymentRequest;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Support\PaymentReceipt;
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
 */
final class MyPaymentsController extends Controller
{
    public function index(Request $request, ListResidentUnits $units, DescribeUnits $describe, DescribeActiveCondominium $condominium): Response
    {
        $userId = (int) $request->user()?->id;
        $resident = $units->handle($userId);

        $requests = PaymentRequest::query()
            ->with('payment')
            ->where('submitted_by', $userId)
            ->latest()->latest('id')
            ->paginate(20)
            ->withQueryString();
        // Con DescribeUnits y no con sus unidades de hoy: una que ya no es suya sigue con su código.
        $described = $describe->handle(array_values(array_unique($requests->getCollection()->map(fn (PaymentRequest $item): int => $item->unit_id)->all())));

        return Inertia::render('condominium/billing/my-payments/index', [
            'bank_account' => BankAccount::query()->first()?->present(),
            'units' => array_map(fn (array $unit) => ['value' => $unit['id'], 'label' => $unit['code'].' · '.$unit['type_label']], $resident),
            'methods' => array_map(fn (PaymentMethod $method) => ['value' => $method->value, 'label' => $method->label()], PaymentMethod::remote()),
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

    public function receipt(PaymentRequest $paymentRequest): StreamedResponse
    {
        return PaymentRequestController::download($paymentRequest);
    }

    /** El recibo del abono que se creó al aprobar la solicitud. */
    public function pdf(PaymentRequest $paymentRequest): HttpResponse
    {
        $payment = $paymentRequest->payment;
        abort_if($payment === null, 404);

        return PaymentReceipt::pdf($payment)->stream('recibo-'.$payment->receiptLabel().'.pdf');
    }
}
