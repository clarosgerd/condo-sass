<?php

declare(strict_types=1);

namespace App\Modules\Payments\Support;

use App\Modules\Payments\Contracts\PaymentProvider;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Exceptions\ProviderDisabled;
use App\Modules\Payments\Providers\SimulatedProvider;
use App\Modules\Payments\Providers\SipProvider;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;

/**
 * V1: el servicio de cada proveedor. Todo pasa por acá, así el simulador no se puede usar en
 * producción por ningún camino: sin este freno, cualquiera daría por pagada su deuda.
 */
final class Providers
{
    public function __construct(private readonly Container $container, private readonly Application $app) {}

    public function allows(ProviderKey $key): bool
    {
        return match ($key) {
            ProviderKey::Sip => SipProvider::configured(),
            ProviderKey::Simulated => config('payments.simulator') === true && ! $this->app->environment('production', 'prod'),
        };
    }

    public function for(ProviderKey $key): PaymentProvider
    {
        if (! $this->allows($key)) {
            throw new ProviderDisabled("El proveedor {$key->value} no se puede usar en este entorno.");
        }

        return match ($key) {
            ProviderKey::Sip => $this->container->make(SipProvider::class),
            ProviderKey::Simulated => $this->container->make(SimulatedProvider::class),
        };
    }
}
