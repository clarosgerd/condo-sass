<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\Providers;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * V3: cierra un QR sin pagar, porque venció o porque se canceló. Antes pregunta si no se pagó recién,
 * y le pide al proveedor que lo deje sin efecto. Si el proveedor no responde, el cobro queda como está.
 */
final class CloseIntent
{
    public function __construct(private readonly SettleIntent $settle, private readonly Providers $providers) {}

    public function handle(int $intentId, IntentStatus $as): IntentStatus
    {
        if ($as !== IntentStatus::Expired && $as !== IntentStatus::Cancelled) {
            throw new InvalidArgumentException('Un cobro se cierra como vencido o cancelado.');
        }

        $status = $this->settle->handle($intentId);

        if (! $status->isOpen()) {
            return $status;
        }

        $intent = PaymentIntent::anyOwner()->findOrFail($intentId);
        $account = $intent->account;
        $this->providers->for($account->provider)->cancel($account, $intent);

        return DB::transaction(function () use ($intentId, $as): IntentStatus {
            $intent = PaymentIntent::anyOwner()->lockForUpdate()->findOrFail($intentId);

            if ($intent->status->isOpen()) {
                $intent->forceFill(['status' => $as])->save();
            }

            return $intent->status;
        });
    }
}
