<?php

declare(strict_types=1);

namespace App\Modules\Payments\Database\Seeders;

use App\Modules\Payments\Actions\EnableSimulator;
use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Support\Providers;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Condominium;
use Illuminate\Database\Seeder;

/**
 * V2: enciende el cobro por QR simulado en Torres del Sur, si el entorno lo permite
 * (PAYMENTS_SIMULATOR). Jardines del Valle queda con su QR propio, así se ven los dos.
 */
final class PaymentsDemoSeeder extends Seeder
{
    public function run(Providers $providers, RunForEachCondominium $forEach, EnableSimulator $enable): void
    {
        if (! $providers->allows(ProviderKey::Simulated)) {
            return;
        }

        // X2: la plataforma, para pagar el plan.
        $enable->handle(platform: true);

        $forEach->handle(function (Condominium $condominium) use ($enable): void {
            if ($condominium->name === 'Torres del Sur') {
                $enable->handle();
            }
        });
    }
}
