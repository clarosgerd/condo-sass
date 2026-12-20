<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Support\TaskFiles;

/**
 * S1: borra un adjunto y su archivo. Queda en la auditoría.
 */
final class DeleteAttachment
{
    public function handle(TaskAttachment $attachment): void
    {
        $attachment->delete();
        TaskFiles::delete($attachment->file_path);
    }
}
