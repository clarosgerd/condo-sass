<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\VisitPhoto;
use App\Modules\Access\Support\VisitPhotos;

/**
 * FV1 (ACC-16): borra una foto de una visita (por ejemplo, salió movida) y su archivo.
 */
final class RemoveVisitPhoto
{
    public function handle(VisitPhoto $photo): void
    {
        $photo->delete();
        VisitPhotos::delete($photo->path);
    }
}
