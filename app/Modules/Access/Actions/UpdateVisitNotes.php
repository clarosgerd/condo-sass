<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\Visit;

/**
 * M2 (ACC-07): cambia las observaciones de una visita. La auditoría del modelo guarda el antes y
 * el después; si el texto es el mismo no queda registro.
 */
final class UpdateVisitNotes
{
    public function handle(Visit $visit, ?string $notes): Visit
    {
        $visit->update(['notes' => $notes]);

        return $visit;
    }
}
