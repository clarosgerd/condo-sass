<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\UtilityProvider;

/**
 * SC2 (doc 23): borra una empresa que no usa ningún medidor ni factura (la policy lo comprueba y la
 * base lo impide con las FK). Para dejar de ofrecerla sin borrarla, se desactiva.
 */
final class DeleteUtilityProvider
{
    public function handle(UtilityProvider $provider): void
    {
        $provider->delete();
    }
}
