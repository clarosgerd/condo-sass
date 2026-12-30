<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\LostFoundStatus;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Support\LostFoundPhotos;
use Illuminate\Support\Facades\DB;

/**
 * LF1 (ACC-19): saca un aviso del tablón. Queda en la base (auditoría) sin la foto, que se borra.
 */
final class RemoveLostFound
{
    public function handle(LostFoundPost $post, int $userId): void
    {
        DB::transaction(function () use ($post, $userId): void {
            $locked = LostFoundPost::query()->whereKey($post->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === LostFoundStatus::Removed) {
                return;
            }

            $photo = $locked->photo_path;
            $locked->forceFill(['status' => LostFoundStatus::Removed, 'removed_at' => now(), 'removed_by' => $userId, 'photo_path' => null])->save();
            DB::afterCommit(fn () => LostFoundPhotos::delete($photo));
        });
    }
}
