<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Plan;

/**
 * D8: borra un plan que ninguna administradora usa (la policy lo comprueba y la base lo impide
 * con la FK). Para dejar de ofrecerlo sin borrarlo, se desactiva.
 */
final class DeletePlan
{
    public function handle(Plan $plan): void
    {
        $plan->delete();
    }
}
