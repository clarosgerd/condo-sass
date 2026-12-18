<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\AnnouncementRead;

/**
 * I2: anota que la persona leyó el comunicado; la primera lectura es la que vale.
 */
final class MarkAnnouncementRead
{
    public function handle(Announcement $announcement, int $userId): void
    {
        AnnouncementRead::query()->insertOrIgnore([
            'condominium_id' => $announcement->condominium_id,
            'announcement_id' => $announcement->id,
            'user_id' => $userId,
            'read_at' => now(),
        ]);
    }
}
