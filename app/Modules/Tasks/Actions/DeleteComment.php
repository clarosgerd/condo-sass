<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\TaskComment;

/**
 * S2: borra un comentario. Queda en la auditoría.
 */
final class DeleteComment
{
    public function handle(TaskComment $comment): void
    {
        $comment->delete();
    }
}
