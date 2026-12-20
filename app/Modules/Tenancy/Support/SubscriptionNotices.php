<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Models\User;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Events\PaymentNeedsReview;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use App\Shared\Money\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * @internal X2: los correos del pago del plan. A quien pagó, cuando se registra o se resuelve; al
 * superadmin, cuando algo no calza. Se llaman después de la transacción.
 */
final class SubscriptionNotices
{
    public function registered(Organization $organization, SubscriptionPayment $payment, ?int $userId): void
    {
        User::query()->find($userId)?->notify(new SubscriptionNotice(
            __('Recibimos el pago del plan de :organization', ['organization' => $organization->name]),
            [__('Registramos :amount. Referencia: :reference', ['amount' => Money::format($payment->amount, $payment->currency), 'reference' => (string) $payment->reference])],
            __('Ver mi plan'),
            route('organization.show', $organization->id),
        ));
    }

    /** X4: el alta de una administradora que se registró sola. */
    public function approved(Organization $organization): void
    {
        Notification::send($this->managers($organization), new SubscriptionNotice(
            __('Ya está el alta de :organization', ['organization' => $organization->name]),
            [
                __('Revisamos tu registro y tu pago. La administradora ya está activa.'),
                __('Te dejamos los primeros pasos: crear tu condominio, cargar las viviendas, armar la cobranza e invitar a tu equipo y a los residentes.'),
            ],
            __('Ver los primeros pasos'),
            route('organization.guide', $organization->id),
        ));
    }

    /** X4: la solicitud no se aprobó o venció. Si pagó algo, se le devuelve. */
    public function rejected(Organization $organization, int $refund): void
    {
        $lines = [__('Motivo: :reason', ['reason' => (string) $organization->reject_reason])];

        if ($refund > 0) {
            $lines[] = __('Te devolvemos :amount por transferencia.', ['amount' => Money::format($refund, SubscriptionAccount::CURRENCY)]);
        }

        Notification::send($this->managers($organization), new SubscriptionNotice(
            __('Tu solicitud para :organization no fue aprobada', ['organization' => $organization->name]),
            $lines,
            __('Ver la solicitud'),
            route('organization.show', $organization->id),
        ));
    }

    public function inReview(PaymentNeedsReview $event): void
    {
        $organization = Organization::query()->find((int) $event->subject['organization_id']);

        if ($organization === null) {
            return;
        }

        Notification::send(User::query()->where('is_superadmin', true)->get(), new SubscriptionNotice(
            __('Un pago del plan de :organization espera tu revisión', ['organization' => $organization->name]),
            [
                __('Entraron :amount y no se registraron solos.', ['amount' => Money::format($event->paidAmount, SubscriptionAccount::CURRENCY)]),
                __('Motivo: :reason', ['reason' => $event->reason]),
            ],
            __('Revisar el pago'),
            route('platform.subscriptions.show', $organization->id),
        ));
    }

    public function resolved(Organization $organization, PaymentIntent $intent): void
    {
        $values = ['amount' => Money::format((int) $intent->paid_amount, $intent->currency), 'organization' => $organization->name];
        $line = match ($intent->resolution) {
            Resolution::Applied => __('Revisamos tu pago de :amount y ya está registrado.', $values),
            Resolution::Refund => __('Te vamos a devolver :amount. Motivo: :reason', [...$values, 'reason' => (string) $intent->resolution_note]),
            Resolution::Refunded => $intent->refund_reference === null
                ? __('Te devolvimos :amount.', $values)
                : __('Te devolvimos :amount. Referencia: :reference', [...$values, 'reference' => $intent->refund_reference]),
            null => null,
        };

        if ($line !== null) {
            $intent->loadMissing('creator')->creator?->notify(new SubscriptionNotice(
                __('Tu pago del plan de :organization', $values),
                [$line],
                __('Ver el pago'),
                route('organization.payments.show', $intent->id),
            ));
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function managers(Organization $organization): Collection
    {
        return User::query()->whereIn('id', $organization->managers()->select('user_id'))->get();
    }
}
