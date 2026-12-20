<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Support\Providers;

/**
 * V1: la cuenta con la que cobra el condominio activo o, con `platform`, la plataforma. Null si no
 * tiene o si su proveedor no se puede usar en este entorno: en ese caso no se ofrece el QR automático.
 * Nunca devuelve la de otro dueño como respaldo.
 */
final class FindPaymentAccount
{
    public function __construct(private readonly Providers $providers) {}

    public function handle(bool $platform = false): ?PaymentAccount
    {
        $account = ($platform ? PaymentAccount::platform() : PaymentAccount::query())->where('is_active', true)->first();

        return $account !== null && $this->providers->allows($account->provider) ? $account : null;
    }
}
