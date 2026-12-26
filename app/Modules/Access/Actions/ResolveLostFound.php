<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\LostFoundStatus;
use App\Modules\Access\Models\LostFoundPost;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * LF1 (ACC-19): el aviso se resuelve (apareció, lo retiraron), con una nota opcional. Queda unos días
 * en el tablón como resuelto.
 */
final class ResolveLostFound
{
    public function handle(LostFoundPost $post, int $userId, ?string $resolution): LostFoundPost
    {
        return DB::transaction(function () use ($post, $userId, $resolution): LostFoundPost {
            $locked = LostFoundPost::query()->whereKey($post->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== LostFoundStatus::Open) {
                throw ValidationException::withMessages(['resolution' => __('El aviso ya está :status.', ['status' => mb_strtolower($locked->status->label())])]);
            }

            $locked->forceFill(['status' => LostFoundStatus::Resolved, 'resolved_at' => now(), 'resolved_by' => $userId, 'resolution' => $resolution])->save();

            return $locked;
        });
    }
}
