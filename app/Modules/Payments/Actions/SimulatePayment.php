<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Enums\RemoteState;
use App\Modules\Payments\Enums\Scenario;
use App\Modules\Payments\Exceptions\ProviderDisabled;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Providers\SimulatedProvider;
use App\Modules\Payments\Support\Providers;

/**
 * V2: hace que pase algo con un QR simulado. Cambia lo que «sabe el banco» y manda el aviso por el
 * mismo camino que uno real.
 */
final class SimulatePayment
{
    public function __construct(
        private readonly Providers $providers,
        private readonly ReceiveNotice $receive,
        private readonly CloseIntent $close,
    ) {}

    public function handle(PaymentIntent $intent, Scenario $scenario): void
    {
        if ($intent->account->provider !== ProviderKey::Simulated) {
            throw new ProviderDisabled('Solo se simula un cobro simulado.');
        }

        $this->providers->for(ProviderKey::Simulated);

        if ($scenario === Scenario::Expired || $scenario === Scenario::Late) {
            $this->close->handle($intent->id, IntentStatus::Expired);
        }

        if ($scenario === Scenario::Expired) {
            return;
        }

        SimulatedProvider::put(
            $intent,
            $scenario === Scenario::Down ? SimulatedProvider::DOWN : RemoteState::Paid->value,
            // Un boliviano de más: siempre es otro monto y nunca queda en cero.
            $scenario === Scenario::WrongAmount ? $intent->amount + 100 : $intent->amount,
        );

        $this->notify($intent);

        if ($scenario === Scenario::RepeatedNotice) {
            $this->notify($intent);
        }
    }

    private function notify(PaymentIntent $intent): void
    {
        $credentials = $intent->account->credentials;

        $this->receive->handle(ProviderKey::Simulated, ['alias' => $intent->reference], $credentials['notice_user'], $credentials['notice_password']);
    }
}
