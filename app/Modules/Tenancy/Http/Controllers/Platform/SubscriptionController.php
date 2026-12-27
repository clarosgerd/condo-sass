<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Actions\QueryIntents;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\CreateSubscriptionCharge;
use App\Modules\Tenancy\Actions\GenerateSubscriptionCharges;
use App\Modules\Tenancy\Actions\RegisterSubscriptionPayment;
use App\Modules\Tenancy\Actions\StartSubscriptionPayment;
use App\Modules\Tenancy\Actions\VoidSubscriptionEntry;
use App\Modules\Tenancy\Enums\ReceiptStatus;
use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Modules\Tenancy\Http\Requests\SubscriptionChargeRequest;
use App\Modules\Tenancy\Http\Requests\SubscriptionPaymentRequest;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use App\Modules\Tenancy\Support\OrganizationUsage;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * J4 (PLT-04): lo que cada administradora le debe a la plataforma, sus cobros y sus pagos. Solo
 * superadmin; la autorización va en cada ruta (`can:`).
 */
final class SubscriptionController extends Controller
{
    public function index(Request $request, QueryIntents $intents): Response
    {
        $owing = $request->boolean('owing');
        $organizations = Organization::query()->with('plan')
            ->select('organizations.*')
            ->selectSub(OrganizationUsage::unitsSubquery(), 'units_count')
            ->orderBy('name')->get();
        $today = SubscriptionAccount::today();
        $accounts = SubscriptionAccount::of(array_values($organizations->pluck('id')->all()), $today);
        $lastPeriods = SubscriptionCharge::query()->current()
            ->groupBy('organization_id')->selectRaw('organization_id, max(period) as last_period')
            ->pluck('last_period', 'organization_id');

        // X2: pagos por QR que no se registraron solos.
        $reviews = $intents->handle(StartSubscriptionPayment::PURPOSE, platform: true)
            ->where('status', IntentStatus::Mismatch)->whereNull('resolution')->get()
            ->countBy(fn (PaymentIntent $intent): int => (int) $intent->subject['organization_id']);
        // X3: y comprobantes de transferencias.
        $receipts = SubscriptionReceipt::query()->where('status', ReceiptStatus::Pending)
            ->groupBy('organization_id')->selectRaw('organization_id, count(*) as total')->pluck('total', 'organization_id');

        $rows = $organizations
            ->map(fn (Organization $organization) => [
                'id' => $organization->id,
                'name' => $organization->name,
                'status' => $organization->status->value,
                'plan' => $organization->plan?->name,
                'monthly_price' => $organization->plan?->monthly_price !== null ? Money::format($organization->plan->monthly_price, SubscriptionAccount::CURRENCY) : null,
                'units' => (int) $organization->getAttribute('units_count'),
                'last_period' => isset($lastPeriods[$organization->id]) ? CarbonImmutable::parse((string) $lastPeriods[$organization->id])->format('m/Y') : null,
                'reviews' => (int) $reviews->get($organization->id, 0) + (int) ($receipts[$organization->id] ?? 0),
                ...SubscriptionAccount::money($accounts[$organization->id]),
            ])
            ->filter(fn (array $row) => ! $owing || $row['balance_minor'] > 0)
            ->values();

        $totals = ['balance' => 0, 'overdue' => 0, 'owing' => 0];
        foreach ($accounts as $account) {
            $totals['balance'] += max(0, $account['balance']);
            $totals['overdue'] += $account['overdue'];
            $totals['owing'] += $account['balance'] > 0 ? 1 : 0;
        }
        $collected = (int) SubscriptionPayment::query()->current()
            ->whereBetween('paid_on', [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()])
            ->sum('amount');

        return Inertia::render('platform/subscriptions/index', [
            'organizations' => $rows,
            'filters' => ['owing' => $owing],
            'totals' => [
                'balance' => Money::format($totals['balance'], SubscriptionAccount::CURRENCY),
                'overdue' => Money::format($totals['overdue'], SubscriptionAccount::CURRENCY),
                'owing' => $totals['owing'],
                'collected_this_month' => Money::format($collected, SubscriptionAccount::CURRENCY),
            ],
            'current_period' => $today->format('Y-m'),
        ]);
    }

    public function show(Organization $organization, QueryIntents $intents): Response
    {
        $organization->load('plan');
        $today = SubscriptionAccount::today();
        $charges = SubscriptionCharge::query()->where('organization_id', $organization->id)->with(['voider:id,name', 'lines'])
            ->orderBy('period')->orderBy('id')->get();
        $payments = SubscriptionPayment::query()->where('organization_id', $organization->id)->with(['recorder:id,name', 'voider:id,name'])
            ->orderBy('paid_on')->orderBy('id')->get();
        $current = $charges->whereNull('voided_at')->values();
        $paid = (int) $payments->whereNull('voided_at')->sum('amount');
        $pending = SubscriptionAccount::pendingByCharge(array_values($current->all()), $paid);

        $billed = $charges->pluck('period')->map(fn ($period) => $period->format('Y-m'))->all();
        $next = $today->startOfMonth();
        while (in_array($next->format('Y-m'), $billed, true)) {
            $next = $next->addMonth();
        }

        return Inertia::render('platform/subscriptions/show', [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'status' => $organization->status->value,
                'contact_email' => $organization->contact_email,
                'plan' => $organization->plan?->name,
                'monthly_price' => $organization->plan?->monthly_price !== null ? Money::toInput($organization->plan->monthly_price) : null,
                'units' => OrganizationUsage::billableUnits($organization->id),
            ],
            'account' => SubscriptionAccount::money(SubscriptionAccount::of([$organization->id], $today)[$organization->id]),
            'charges' => $charges->reverse()->values()->map(fn (SubscriptionCharge $charge) => [
                'id' => $charge->id,
                'period' => $charge->period->format('m/Y'),
                'plan' => $charge->plan_name,
                'units' => $charge->billable_units,
                'amount' => Money::format($charge->amount, $charge->currency),
                'due_date' => $charge->due_date->toDateString(),
                'notes' => $charge->notes,
                'lines' => $charge->presentLines(),
                'status' => $charge->voided_at !== null ? 'voided' : SubscriptionAccount::chargeStatus($charge, $pending[$charge->id] ?? 0, $today),
                'pending' => Money::format($pending[$charge->id] ?? 0, $charge->currency),
                'voided' => $charge->voided_at === null ? null : ['by' => $charge->voider?->name, 'reason' => $charge->void_reason],
            ]),
            'payments' => $payments->reverse()->values()->map(fn (SubscriptionPayment $payment) => [
                'id' => $payment->id,
                'paid_on' => $payment->paid_on->toDateString(),
                'amount' => Money::format($payment->amount, $payment->currency),
                'method' => $payment->method->label(),
                'reference' => $payment->reference,
                'notes' => $payment->notes,
                'recorded_by' => $payment->recorder?->name,
                'voided' => $payment->voided_at === null ? null : ['by' => $payment->voider?->name, 'reason' => $payment->void_reason],
            ]),
            'qr_reviews' => $intents->handle(StartSubscriptionPayment::PURPOSE, platform: true)
                ->where('status', IntentStatus::Mismatch)->whereJsonContains('subject', ['organization_id' => $organization->id])
                ->with('creator:id,name')->orderByDesc('paid_at')->get()
                ->map(fn (PaymentIntent $intent) => [
                    'id' => $intent->id,
                    'reference' => $intent->reference,
                    'payer' => $intent->creator?->name,
                    'amount' => $intent->amount,
                    'paid_amount' => $intent->paid_amount,
                    'paid_at' => $intent->paid_at?->toIso8601String(),
                    'reason' => $intent->review_reason?->label(),
                    'status_label' => $intent->displayLabel(),
                    'resolution' => $intent->resolution?->value,
                    'resolution_note' => $intent->resolution_note,
                    'refunded_on' => $intent->refunded_on?->toDateString(),
                    'refund_reference' => $intent->refund_reference,
                ]),
            'receipts' => $organization->subscriptionReceipts()->with(['submitter:id,name'])->latest('id')->limit(30)->get()
                ->map(fn (SubscriptionReceipt $receipt) => [
                    'id' => $receipt->id,
                    'paid_on' => $receipt->paid_on->toDateString(),
                    'amount' => Money::format($receipt->amount, $receipt->currency),
                    'reference' => $receipt->reference,
                    'receipt_name' => $receipt->receipt_name,
                    'submitter' => $receipt->submitter?->name,
                    'status' => $receipt->status->value,
                    'status_label' => $receipt->status->label(),
                    'reject_reason' => $receipt->reject_reason,
                ]),
            'methods' => array_map(fn (SubscriptionPaymentMethod $method) => ['value' => $method->value, 'label' => $method->label()], SubscriptionPaymentMethod::cases()),
            'defaults' => ['period' => $next->format('Y-m'), 'today' => $today->toDateString()],
        ]);
    }

    public function storeCharge(SubscriptionChargeRequest $request, Organization $organization, CreateSubscriptionCharge $create): RedirectResponse
    {
        $charge = $create->handle($organization, $request->chargeData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cobro de :period registrado.', ['period' => $charge->period->format('m/Y')])]);

        return to_route('platform.subscriptions.show', $organization);
    }

    public function storePayment(SubscriptionPaymentRequest $request, Organization $organization, RegisterSubscriptionPayment $register): RedirectResponse
    {
        $register->handle($organization, $request->paymentData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Pago registrado.')]);

        return to_route('platform.subscriptions.show', $organization);
    }

    public function voidCharge(Request $request, Organization $organization, SubscriptionCharge $subscriptionCharge, VoidSubscriptionEntry $void): RedirectResponse
    {
        $void->handle($subscriptionCharge, $this->reason($request), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cobro anulado.')]);

        return to_route('platform.subscriptions.show', $organization);
    }

    public function voidPayment(Request $request, Organization $organization, SubscriptionPayment $subscriptionPayment, VoidSubscriptionEntry $void): RedirectResponse
    {
        $void->handle($subscriptionPayment, $this->reason($request), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Pago anulado.')]);

        return to_route('platform.subscriptions.show', $organization);
    }

    public function generate(Request $request, GenerateSubscriptionCharges $generate): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m']]);
        $period = CarbonImmutable::createFromFormat('Y-m-d', $data['period'].'-01')->startOfDay();
        $result = $generate->handle($period, $request->user()?->id);

        $message = trans_choice('Se generó :count cobro de :period.|Se generaron :count cobros de :period.', $result['created'], ['count' => $result['created'], 'period' => $period->format('m/Y')]);
        if ($result['without_price'] !== []) {
            $message .= ' '.__('Sin precio en su plan (cobrales a mano): :names.', ['names' => implode(', ', $result['without_price'])]);
        }

        Inertia::flash('toast', ['type' => $result['created'] > 0 ? 'success' : 'info', 'message' => $message]);

        return to_route('platform.subscriptions.index');
    }

    private function reason(Request $request): string
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);

        return trim($data['reason']);
    }
}
