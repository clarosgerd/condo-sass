<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ApprovePaymentRequest;
use App\Modules\Billing\Actions\RejectPaymentRequest;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\PaymentRequestStatus;
use App\Modules\Billing\Http\Requests\RejectPaymentRequestRequest;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\UnitCredit;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * G3 (BIL-08): la administración revisa las solicitudes de pago de los residentes. Por defecto se ven
 * las pendientes, las más viejas primero. La autorización va en cada ruta (`can:`).
 */
final class PaymentRequestController extends Controller
{
    public function index(Request $request, DescribeUnits $describe): Response
    {
        $listing = Listing::fromRequest($request, [
            'created_at' => 'created_at',
            'paid_on' => 'paid_on',
            'amount' => 'amount',
        ], defaultSort: 'created_at', defaultDirection: 'asc');
        $rawStatus = (string) $request->query('status', PaymentRequestStatus::Pending->value);
        $status = $rawStatus === 'all' ? null : (PaymentRequestStatus::tryFrom($rawStatus) ?? PaymentRequestStatus::Pending);

        $query = PaymentRequest::query()
            ->with('submitter:id,name')
            ->when($status !== null, fn ($query) => $query->where('status', $status));

        $listing->search($query, ['reference']);
        $listing->sort($query)->orderBy('id');

        $page = $listing->paginate($query);
        $described = $describe->handle(array_values($page->getCollection()->map(fn (PaymentRequest $item): int => $item->unit_id)->all()));

        return Inertia::render('condominium/billing/payment-requests/index', [
            'requests' => $page->through(fn (PaymentRequest $item) => [
                ...self::present($item),
                'unit' => $described[$item->unit_id]['code'] ?? '—',
            ]),
            'filters' => [...$listing->filters(), 'status' => $status->value ?? 'all'],
            'statuses' => [
                ...array_map(fn (PaymentRequestStatus $case) => ['value' => $case->value, 'label' => $case->label()], PaymentRequestStatus::cases()),
                ['value' => 'all', 'label' => __('Todas')],
            ],
            'pending_requests' => self::pendingCount(),
            'can' => ['manage_bank' => Gate::allows('update', BankAccount::class)],
        ]);
    }

    public function show(PaymentRequest $paymentRequest, DescribeUnits $describe): Response
    {
        $paymentRequest->load(['submitter:id,name,email', 'reviewer:id,name', 'payment']);
        $unit = $describe->handle([$paymentRequest->unit_id])[$paymentRequest->unit_id] ?? null;

        return Inertia::render('condominium/billing/payment-requests/show', [
            'request' => [
                ...self::present($paymentRequest),
                'unit' => $unit['code'] ?? '—',
                'unit_type' => $unit['type_label'] ?? null,
                'submitter_email' => $paymentRequest->submitter?->email,
                'notes' => $paymentRequest->notes,
                'receipt_name' => $paymentRequest->receipt_name,
                'reviewed_by' => $paymentRequest->reviewer?->name,
                'reviewed_at' => $paymentRequest->reviewed_at?->toIso8601String(),
                'rejection_reason' => $paymentRequest->rejection_reason,
                'payment_id' => $paymentRequest->payment_id,
                'receipt_number' => $paymentRequest->payment?->receiptLabel(),
            ],
            // Para decidir: lo que la unidad debe hoy y lo que tiene a favor.
            'unit_debt' => (int) Charge::query()
                ->where('unit_id', $paymentRequest->unit_id)
                ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
                ->sum(DB::raw('amount - paid_amount')),
            'unit_credit' => UnitCredit::forUnit($paymentRequest->unit_id),
            'can' => ['review' => Gate::allows('review', $paymentRequest)],
        ]);
    }

    public function approve(PaymentRequest $paymentRequest, Request $request, ApprovePaymentRequest $approve): RedirectResponse
    {
        $approved = $approve->handle($paymentRequest, $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Solicitud aprobada: se registró el abono con el recibo N.º :number.', [
            'number' => $approved->payment?->receiptLabel(),
        ])]);

        return to_route('condominium.billing.payment-requests.show', $approved);
    }

    public function reject(PaymentRequest $paymentRequest, RejectPaymentRequestRequest $request, RejectPaymentRequest $reject): RedirectResponse
    {
        $reject->handle($paymentRequest, $request->string('reason')->toString(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Solicitud rechazada: le avisamos al residente.')]);

        return to_route('condominium.billing.payment-requests.show', $paymentRequest);
    }

    public function receipt(PaymentRequest $paymentRequest): StreamedResponse
    {
        return self::download($paymentRequest);
    }

    /** El comprobante de una solicitud (lo usan la administración y el residente). */
    public static function download(PaymentRequest $paymentRequest): StreamedResponse
    {
        $disk = Storage::disk(ReceiptFiles::DISK);
        abort_unless($disk->exists($paymentRequest->receipt_path), 404);

        return $disk->download($paymentRequest->receipt_path, $paymentRequest->receipt_name);
    }

    /** Cuántas solicitudes esperan revisión (el contador de la pestaña). */
    public static function pendingCount(): int
    {
        return PaymentRequest::query()->where('status', PaymentRequestStatus::Pending)->count();
    }

    /**
     * @return array{id: int, created_at: string|null, paid_on: string, submitter: string|null, method: string, method_label: string, amount: int, reference: string|null, status: string, status_label: string}
     */
    public static function present(PaymentRequest $request): array
    {
        return [
            'id' => $request->id,
            'created_at' => $request->created_at?->toIso8601String(),
            'paid_on' => $request->paid_on->toDateString(),
            'submitter' => $request->submitter?->name,
            'method' => $request->method->value,
            'method_label' => $request->method->label(),
            'amount' => $request->amount,
            'reference' => $request->reference,
            'status' => $request->status->value,
            'status_label' => $request->status->label(),
        ];
    }
}
