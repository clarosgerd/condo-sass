<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\RegisterRefund;
use App\Modules\Billing\Http\Requests\RefundRequest;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * G4 (BIL-10): reintegros. Se registran desde el abono que tiene el saldo a favor y se listan en su
 * pestaña de Abonos. La autorización va en cada ruta (`can:`).
 */
final class RefundController extends Controller
{
    public function index(Request $request, DescribeUnits $describe): Response
    {
        $listing = Listing::fromRequest($request, [
            'refunded_on' => 'refunded_on',
            'amount' => 'amount',
        ], defaultSort: 'refunded_on', defaultDirection: 'desc');

        $query = Refund::query()->with(['payment:id,receipt_number', 'recorder:id,name']);
        $listing->search($query, ['reason', 'reference']);
        $listing->sort($query)->orderByDesc('id');

        $page = $listing->paginate($query);
        $described = $describe->handle(array_values($page->getCollection()->map(fn (Refund $refund): int => $refund->unit_id)->all()));

        return Inertia::render('condominium/billing/refunds/index', [
            'refunds' => $page->through(fn (Refund $refund) => [
                ...self::present($refund),
                'unit' => $described[$refund->unit_id]['code'] ?? '—',
                'payment_id' => $refund->payment_id,
                'receipt_number' => $refund->payment->receiptLabel(),
            ]),
            'filters' => $listing->filters(),
            'pending_requests' => PaymentRequestController::pendingCount(),
            'can' => ['manage_bank' => Gate::allows('update', BankAccount::class)],
        ]);
    }

    public function store(Payment $payment, RefundRequest $request, RegisterRefund $register): RedirectResponse
    {
        $register->handle($payment, $request->refundData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reintegro registrado.')]);

        return to_route('condominium.billing.payments.show', $payment);
    }

    /**
     * @return array{id: int, refunded_on: string, method: string, method_label: string, amount: int, reason: string, reference: string|null, recorded_by: string|null}
     */
    public static function present(Refund $refund): array
    {
        return [
            'id' => $refund->id,
            'refunded_on' => $refund->refunded_on->toDateString(),
            'method' => $refund->method->value,
            'method_label' => $refund->method->label(),
            'amount' => $refund->amount,
            'reason' => $refund->reason,
            'reference' => $refund->reference,
            'recorded_by' => $refund->recorder?->name,
        ];
    }
}
