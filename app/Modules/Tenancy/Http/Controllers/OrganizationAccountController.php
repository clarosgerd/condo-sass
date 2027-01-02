<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Payments\Actions\FindPaymentAccount;
use App\Modules\Payments\Actions\QueryIntents;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\StartSubscriptionPayment;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use App\Modules\Tenancy\Support\OrganizationUsage;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Modules\Tenancy\Support\SubscriptionReceiptFiles;
use App\Modules\Tenancy\Support\UsageRate;
use App\Shared\Money\Money;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * X1 y X2: la cuenta de una administradora con la plataforma, para quien responde por ella: su plan, sus
 * cobros y sus pagos, y el pago por QR. Entra aunque esté suspendida: así puede ponerse al día.
 */
final class OrganizationAccountController extends Controller
{
    public function __construct(private readonly FindPaymentAccount $accounts, private readonly QueryIntents $intents) {}

    /** La primera que tiene a cargo; casi siempre es la única. */
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->show(self::managedBy($user)->firstOrFail(), $user);
    }

    public function show(Organization $organization, #[CurrentUser] User $user): Response
    {
        $organization->load(['plan', 'nextPlan']);
        $today = SubscriptionAccount::today();
        // Lo anulado y las notas internas son de la plataforma.
        $charges = SubscriptionCharge::query()->current()->where('organization_id', $organization->id)->with('lines')
            ->orderBy('period')->orderBy('id')->get();
        $payments = SubscriptionPayment::query()->current()->where('organization_id', $organization->id)
            ->orderByDesc('paid_on')->orderByDesc('id')->get();
        $pending = SubscriptionAccount::pendingByCharge(array_values($charges->all()), (int) $payments->sum('amount'));
        $account = SubscriptionAccount::of([$organization->id], $today)[$organization->id];
        $plan = $organization->plan;
        $usageRate = $organization->usage_rate ?? $plan->usage_rate ?? 0;

        return Inertia::render('organization/plan', [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'status' => $organization->status->value,
                'reject_reason' => $organization->reject_reason,
                'plan' => $plan?->name,
                // SP3: la Demo no se cobra ni cambia de plan; se reinicia todos los días (LP2).
                'is_demo' => (bool) $plan?->is_demo,
                'monthly_price' => $plan?->monthly_price === null ? null : Money::format($plan->monthly_price, SubscriptionAccount::CURRENCY),
                // SP1: precio por vivienda facturable.
                'unit_price' => $plan?->unit_price ? Money::format($plan->unit_price, SubscriptionAccount::CURRENCY) : null,
                'units' => OrganizationUsage::billableUnits($organization->id),
                'max_units' => $plan?->max_units,
                // PL2: el porcentaje por uso que rige (el propio o el del plan); null si no hay.
                'usage_rate' => $usageRate > 0 ? UsageRate::label($usageRate) : null,
            ],
            // X6: otro plan, desde el mes siguiente.
            'plan_change' => [
                'from' => $today->startOfMonth()->addMonthNoOverflow()->toDateString(),
                'next' => $organization->nextPlan === null ? null : [
                    'name' => $organization->nextPlan->name,
                    'monthly_price' => $organization->nextPlan->monthly_price === null ? null : Money::format($organization->nextPlan->monthly_price, SubscriptionAccount::CURRENCY),
                    'from' => $organization->next_plan_from?->toDateString(),
                ],
                'plans' => $organization->isActive() ? Plan::query()->offered()
                    ->orderByRaw('max_units is null')->orderBy('max_units')->orderBy('name')->get()
                    ->map(fn (Plan $option): array => [
                        'id' => $option->id,
                        'name' => $option->name,
                        'max_units' => $option->max_units,
                        'monthly_price' => Money::format((int) $option->monthly_price, SubscriptionAccount::CURRENCY),
                        'unit_price' => $option->unit_price ? Money::format($option->unit_price, SubscriptionAccount::CURRENCY) : null,
                        'current' => $option->id === $organization->plan_id,
                    ])->values() : [],
            ],
            'organizations' => self::managedBy($user)->get()->map(fn (Organization $own): array => ['value' => $own->id, 'label' => $own->name]),
            'account' => SubscriptionAccount::money($account),
            'can_pay' => $account['balance'] > 0 && $this->accounts->handle(platform: true) !== null,
            'intents' => $this->openIntents($organization, $user),
            // X3: transferencias con comprobante.
            'bank' => self::bank(),
            'receipt_max_kb' => SubscriptionReceiptFiles::MAX_KB,
            'today' => $today->toDateString(),
            'receipts' => $organization->subscriptionReceipts()->latest('id')->limit(20)->get()->map(fn (SubscriptionReceipt $receipt): array => [
                'id' => $receipt->id,
                'paid_on' => $receipt->paid_on->toDateString(),
                'amount' => Money::format($receipt->amount, $receipt->currency),
                'reference' => $receipt->reference,
                'receipt_name' => $receipt->receipt_name,
                'status' => $receipt->status->value,
                'status_label' => $receipt->status->label(),
                'reject_reason' => $receipt->reject_reason,
            ]),
            'charges' => $charges->reverse()->values()->map(fn (SubscriptionCharge $charge): array => [
                'id' => $charge->id,
                'period' => $charge->period->format('m/Y'),
                'plan' => $charge->plan_name,
                'units' => $charge->billable_units,
                'amount' => Money::format($charge->amount, $charge->currency),
                'lines' => $charge->presentLines(),
                'pending' => Money::format($pending[$charge->id] ?? 0, $charge->currency),
                'due_date' => $charge->due_date->toDateString(),
                'status' => SubscriptionAccount::chargeStatus($charge, $pending[$charge->id] ?? 0, $today),
            ]),
            'payments' => $payments->map(fn (SubscriptionPayment $payment): array => [
                'id' => $payment->id,
                'paid_on' => $payment->paid_on->toDateString(),
                'amount' => Money::format($payment->amount, $payment->currency),
                'method' => $payment->method->label(),
                'reference' => $payment->reference,
            ]),
        ]);
    }

    public function pay(Organization $organization, #[CurrentUser] User $user, StartSubscriptionPayment $start): RedirectResponse
    {
        return to_route('organization.payments.show', $start->handle($organization, $user->id)->id);
    }

    /**
     * X3: la cuenta de la plataforma para transferir, si está configurada.
     *
     * @return array{bank: string, holder: string, account: string, tax_id: string|null}|null
     */
    private static function bank(): ?array
    {
        $bank = config('platform.bank');

        return is_array($bank) && ($bank['account'] ?? '') !== '' ? [
            'bank' => (string) $bank['name'],
            'holder' => (string) $bank['holder'],
            'account' => (string) $bank['account'],
            'tax_id' => ($bank['tax_id'] ?? '') === '' ? null : (string) $bank['tax_id'],
        ] : null;
    }

    /**
     * @return Builder<Organization>
     */
    private static function managedBy(User $user): Builder
    {
        return Organization::query()->whereHas('managers', fn (Builder $query) => $query->where('user_id', $user->id))->orderBy('name')->orderBy('id');
    }

    /**
     * Los QR propios que siguen sirviendo y los pagos que esperan una decisión o la devolución.
     *
     * @return list<array{id: int, amount: int, status_label: string}>
     */
    private function openIntents(Organization $organization, User $user): array
    {
        return array_values($this->intents->handle(StartSubscriptionPayment::PURPOSE, platform: true)
            ->where('created_by', $user->id)
            ->whereJsonContains('subject', ['organization_id' => $organization->id])
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('status', IntentStatus::Pending)->where('expires_at', '>', now()))
                ->orWhere(fn (Builder $query) => $query->where('status', IntentStatus::Mismatch)
                    ->where(fn (Builder $query) => $query->whereNull('resolution')->orWhere('resolution', Resolution::Refund))))
            ->orderByDesc('id')->get()
            ->map(fn (PaymentIntent $intent): array => [
                'id' => $intent->id,
                'amount' => $intent->paid_amount ?? $intent->amount,
                'status_label' => $intent->displayLabel(),
            ])->all());
    }
}
