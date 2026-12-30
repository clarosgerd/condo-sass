<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AccessSettings;
use App\Modules\Access\Models\VisitPhoto;
use App\Modules\Access\Support\VisitPhotos;
use Carbon\CarbonInterface;

/**
 * FV1 (ACC-16): borra las fotos de visitas del condominio activo que pasaron su plazo
 * (access_settings.visit_photo_days, 30 por defecto), con sus archivos. La visita queda.
 * Idempotente.
 */
final class PurgeVisitPhotos
{
    /** @return int cuántas borró */
    public function handle(?CarbonInterface $now = null): int
    {
        $limit = ($now ?? now())->copy()->subDays(AccessSettings::current()->visit_photo_days);
        $deleted = 0;

        VisitPhoto::query()->where('created_at', '<', $limit)->orderBy('id')
            ->chunkById(200, function ($photos) use (&$deleted): void {
                foreach ($photos as $photo) {
                    $photo->delete();
                    VisitPhotos::delete($photo->path);
                    $deleted++;
                }
            });

        return $deleted;
    }
}
