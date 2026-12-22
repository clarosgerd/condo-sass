<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Models\PaymentAccount;
use Illuminate\Support\Str;

/**
 * V2: una cuenta simulada para el condominio activo o para la plataforma. Si ya la tiene, no la cambia.
 */
final class EnableSimulator
{
    public function __construct(private readonly FindPaymentAccount $find, private readonly SavePaymentAccount $save) {}

    public function handle(bool $platform = false): PaymentAccount
    {
        $current = $this->find->handle($platform);

        return $current?->provider === ProviderKey::Simulated
            ? $current
            : $this->save->handle(ProviderKey::Simulated, ['notice_user' => 'simulador', 'notice_password' => Str::random(40)], $platform);
    }
}
