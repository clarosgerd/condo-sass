<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Actions\ConfirmRefund;
use App\Modules\Payments\Actions\ResolveIntent;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\ApplyReviewedSubscriptionPayment;
use App\Modules\Tenancy\Actions\StartSubscriptionPayment;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Modules\Tenancy\Support\SubscriptionNotices;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * X2: los pagos del plan por QR que no se registraron solos. Se aplican o se devuelven; la devolución se
 * hace desde el banco y acá se confirma.
 */
final class SubscriptionReviewController extends Controller
{
    public function apply(Request $request, Organization $organization, PaymentIntent $intent, ApplyReviewedSubscriptionPayment $apply): RedirectResponse
    {
        self::ensureOf($organization, $intent);
        $apply->handle($organization, $intent->id, (int) $request->user()?->id);

        return self::done($organization, __('Pago aplicado: ya está en la cuenta.'));
    }

    public function refund(Request $request, Organization $organization, PaymentIntent $intent, ResolveIntent $resolve, SubscriptionNotices $notices): RedirectResponse
    {
        self::ensureOf($organization, $intent);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], attributes: ['reason' => __('motivo')]);
        $notices->resolved($organization, $resolve->handle($intent->id, Resolution::Refund, (int) $request->user()?->id, ['note' => trim($data['reason'])], platform: true));

        return self::done($organization, __('Marcado para devolver. Cuando hagas la devolución, confirmala acá.'));
    }

    public function refunded(Request $request, Organization $organization, PaymentIntent $intent, ConfirmRefund $confirm, SubscriptionNotices $notices): RedirectResponse
    {
        self::ensureOf($organization, $intent);
        $data = $request->validate([
            'refunded_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], attributes: ['refunded_on' => __('fecha'), 'reference' => __('referencia')]);
        $notices->resolved($organization, $confirm->handle(
            $intent->id,
            CarbonImmutable::parse($data['refunded_on']),
            $data['reference'] ?? null,
            (int) $request->user()?->id,
            SubscriptionAccount::TIMEZONE,
            platform: true,
        ));

        return self::done($organization, __('Devolución registrada.'));
    }

    private static function ensureOf(Organization $organization, PaymentIntent $intent): void
    {
        abort_unless($intent->purpose === StartSubscriptionPayment::PURPOSE && (int) $intent->subject['organization_id'] === $organization->id, 404);
    }

    private static function done(Organization $organization, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('platform.subscriptions.show', $organization);
    }
}
