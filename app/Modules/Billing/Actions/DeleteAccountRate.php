<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\AccountRate;
use Illuminate\Support\Facades\DB;

/**
 * E3: quita una versión de la tarifa con sus ajustes; vuelve a valer la versión anterior. Desde F2,
 * una versión con la que ya se generaron cargos no se quita.
 */
final class DeleteAccountRate
{
    public function handle(AccountRate $rate): void
    {
        DB::transaction(function () use ($rate): void {
            foreach ($rate->overrides()->get() as $override) {
                $override->setRelation('rate', $rate);
                $override->delete();
            }

            $rate->delete();
        });
    }
}
