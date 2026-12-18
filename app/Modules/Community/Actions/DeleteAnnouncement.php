<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Models\Announcement;

/**
 * I2: borra un comunicado con sus lecturas (queda en la auditoría). Un publicado deja de verse.
 */
final class DeleteAnnouncement
{
    public function handle(Announcement $announcement): void
    {
        $announcement->delete();
    }
}
