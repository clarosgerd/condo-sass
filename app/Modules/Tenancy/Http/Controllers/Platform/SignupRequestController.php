<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Payments\Actions\QueryIntents;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\RejectOrganization;
use App\Modules\Tenancy\Actions\StartSubscriptionPayment;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Enums\ReceiptStatus;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * X4: la bandeja de solicitudes de registro. El superadmin revisa el pago y da el alta, o la rechaza
 * con un motivo.
 */
final class SignupRequestController extends Controller
{
    private const int REJECTED_LIMIT = 50;

    public function index(Request $request, QueryIntents $intents): Response
    {
        $rejected = $request->query('estado') === 'rechazadas';
        $organizations = Organization::query()->with(['plan', 'managers.user:id,name,email'])
            ->where('status', $rejected ? OrganizationStatus::Rejected : OrganizationStatus::Pending)
            ->when($rejected, fn ($query) => $query->latest('rejected_at')->limit(self::REJECTED_LIMIT), fn ($query) => $query->orderBy('requested_at')->orderBy('id'))
            ->get();
        $ids = $organizations->pluck('id')->all();
        $today = SubscriptionAccount::today();

        $due = SubscriptionCharge::query()->whereIn('organization_id', $ids)
            ->groupBy('organization_id')->selectRaw('organization_id, min(due_date) as due')->pluck('due', 'organization_id');
        $paid = SubscriptionPayment::query()->current()->whereIn('organization_id', $ids)
            ->groupBy('organization_id')->selectRaw('organization_id, sum(amount) as total')->pluck('total', 'organization_id');
        $receipts = SubscriptionReceipt::query()->where('status', ReceiptStatus::Pending)->whereIn('organization_id', $ids)
            ->groupBy('organization_id')->selectRaw('organization_id, count(*) as total')->pluck('total', 'organization_id');
        $qr = $intents->handle(StartSubscriptionPayment::PURPOSE, platform: true)
            ->where('status', IntentStatus::Mismatch)->whereNull('resolution')->get()
            ->countBy(fn (PaymentIntent $intent): int => (int) $intent->subject['organization_id']);
        $rejecters = User::query()->whereIn('id', $organizations->pluck('rejected_by')->filter())->pluck('name', 'id');

        return Inertia::render('platform/signups/index', [
            'rejected' => $rejected,
            'counts' => [
                'pending' => Organization::query()->where('status', OrganizationStatus::Pending)->count(),
                'rejected' => Organization::query()->where('status', OrganizationStatus::Rejected)->count(),
            ],
            'requests' => $organizations->map(function (Organization $organization) use ($due, $paid, $receipts, $qr, $rejecters, $today): array {
                $dueDate = isset($due[$organization->id]) ? CarbonImmutable::parse((string) $due[$organization->id], SubscriptionAccount::TIMEZONE) : null;
                $paidAmount = (int) ($paid[$organization->id] ?? 0);
                /** @var OrganizationManager|null $manager */
                $manager = $organization->managers->first();

                return [
                    'id' => $organization->id,
                    'name' => $organization->name,
                    'plan' => $organization->plan?->name,
                    'monthly_price' => $organization->plan?->monthly_price === null ? null : Money::format($organization->plan->monthly_price, SubscriptionAccount::CURRENCY),
                    'manager' => $manager === null ? null : ['name' => $manager->user->name, 'email' => $manager->user->email],
                    'phone' => $organization->phone,
                    'tax_id' => $organization->tax_id,
                    'requested_on' => $organization->requested_at?->setTimezone(SubscriptionAccount::TIMEZONE)->toDateString(),
                    'due_date' => $dueDate?->toDateString(),
                    'overdue' => $dueDate !== null && $dueDate->lt($today),
                    'paid' => Money::format($paidAmount, SubscriptionAccount::CURRENCY),
                    'paid_minor' => $paidAmount,
                    'reviews' => (int) ($receipts[$organization->id] ?? 0) + (int) $qr->get($organization->id, 0),
                    'rejected_on' => $organization->rejected_at?->setTimezone(SubscriptionAccount::TIMEZONE)->toDateString(),
                    'rejected_by' => $organization->rejected_by === null ? null : ($rejecters[$organization->rejected_by] ?? null),
                    'expired' => $organization->rejected_at !== null && $organization->rejected_by === null,
                    'reject_reason' => $organization->reject_reason,
                ];
            })->values(),
        ]);
    }

    public function reject(Request $request, Organization $organization, RejectOrganization $reject): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], attributes: ['reason' => __('motivo')]);
        $reject->handle($organization, trim((string) $data['reason']), (int) $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Solicitud rechazada. Le avisamos por correo.')]);

        return back();
    }
}
