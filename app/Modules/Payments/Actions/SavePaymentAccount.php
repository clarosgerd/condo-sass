<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Support\Providers;
use Illuminate\Support\Facades\DB;

/**
 * V1 (PAY-01): deja una cuenta de cobro activa para el condominio activo o, con `platform`, para la
 * plataforma. La anterior no se borra ni se pisa: los QR que generó se siguen consultando con ella.
 */
final class SavePaymentAccount
{
    public function __construct(private readonly Providers $providers) {}

    /**
     * @param  array<string, string>  $credentials
     */
    public function handle(ProviderKey $provider, array $credentials, bool $platform = false): PaymentAccount
    {
        $this->providers->for($provider);

        return DB::transaction(function () use ($provider, $credentials, $platform): PaymentAccount {
            ($platform ? PaymentAccount::platform() : PaymentAccount::query())->where('is_active', true)->lockForUpdate()->get()
                ->each(fn (PaymentAccount $previous) => $previous->update(['is_active' => false]));

            $account = new PaymentAccount(['provider' => $provider, 'credentials' => $credentials, 'is_active' => true]);
            $account->is_platform = $platform;
            $account->save();

            return $account;
        });
    }
}
