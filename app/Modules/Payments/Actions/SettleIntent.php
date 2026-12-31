<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Enums\RemoteState;
use App\Modules\Payments\Enums\ReviewReason;
use App\Modules\Payments\Events\PaymentConfirmed;
use App\Modules\Payments\Events\PaymentNeedsReview;
use App\Modules\Payments\Exceptions\CannotApplyPayment;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\OwnerContext;
use App\Modules\Payments\Support\Providers;
use App\Modules\Payments\Support\RemoteStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * V3 (PAY-03, PAY-04, PAY-06): pregunta al proveedor en qué está un cobro y lo registra. Es el único
 * lugar donde un cobro pasa a pagado, llegue por un aviso o por la consulta periódica.
 *
 * La pregunta va antes de la transacción y la decisión adentro, con la fila bloqueada: si dos avisos
 * llegan a la vez, el segundo encuentra el cobro ya registrado y no hace nada.
 */
final class SettleIntent
{
    public function __construct(private readonly Providers $providers, private readonly OwnerContext $owner, private readonly TenantContext $tenant) {}

    public function handle(int $intentId): IntentStatus
    {
        $intent = PaymentIntent::anyOwner()->findOrFail($intentId);

        if ($intent->status->isSettled()) {
            return $intent->status;
        }

        return $this->owner->run($intent, function () use ($intent): IntentStatus {
            $account = $intent->account;
            $remote = $this->providers->for($account->provider)->status($account, $intent);

            return DB::transaction(fn (): IntentStatus => $this->apply($intent->id, $remote));
        });
    }

    private function apply(int $intentId, RemoteStatus $remote): IntentStatus
    {
        $intent = PaymentIntent::anyOwner()->lockForUpdate()->findOrFail($intentId);

        if ($intent->status->isSettled()) {
            return $intent->status;
        }

        $intent->checked_at = now()->toImmutable();

        if ($remote->state === RemoteState::Paid) {
            $this->paid($intent, $remote);
        } elseif ($intent->status->isOpen() && $remote->state !== RemoteState::Pending) {
            $intent->status = $remote->state === RemoteState::Expired ? IntentStatus::Expired : IntentStatus::Cancelled;
        }

        $intent->save();

        return $intent->status;
    }

    /** El dinero entró. Lo que no calza queda en revisión: nunca se descarta ni se aplica en silencio. */
    private function paid(PaymentIntent $intent, RemoteStatus $remote): void
    {
        $reason = match (true) {
            $remote->paidAmount !== $intent->amount => ReviewReason::Amount,
            ! $intent->status->isOpen() => ReviewReason::Late,
            default => null,
        };

        if ($reason === null) {
            try {
                // En su propio punto de guardado: si no se puede aplicar, se deshace solo eso.
                DB::transaction(fn () => Event::dispatch(new PaymentConfirmed(
                    $intent->id,
                    $intent->reference,
                    $intent->purpose,
                    $intent->subject,
                    $intent->amount,
                    $intent->currency,
                    $remote->paidAt ?? now()->toImmutable(),
                    $intent->created_by,
                )));
            } catch (CannotApplyPayment) {
                $reason = ReviewReason::Unapplied;
            }
        }

        $intent->status = $reason === null ? IntentStatus::Paid : IntentStatus::Mismatch;
        $intent->review_reason = $reason;
        $intent->paid_amount = $remote->paidAmount;
        $intent->paid_at = $remote->paidAt ?? now()->toImmutable();

        if ($reason !== null) {
            $this->tenant->afterCommit(fn () => Event::dispatch(new PaymentNeedsReview($intent->id, $intent->purpose, $intent->subject, $remote->paidAmount, $reason->label())));
        }
    }
}
