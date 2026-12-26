<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Enums\LostFoundStatus;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Support\LostFoundPhotos;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * LF1 (ACC-19): la foto de un aviso para la app, por URL firmada. La API la da después de verificar
 * el permiso; la firma, que vence a los pocos minutos, es la autorización (como las fotos de áreas).
 */
final class SignedLostFoundPhotoController extends Controller
{
    public const int MINUTES = 10;

    public static function url(LostFoundPost $post): ?string
    {
        return $post->photo_path === null ? null : URL::temporarySignedRoute('condominium.lost-found.signed.photo', now()->addMinutes(self::MINUTES), [
            'condominium' => $post->condominium_id, 'post' => $post->id, 'v' => $post->updated_at?->getTimestamp(),
        ]);
    }

    public function photo(int $condominium, int $post, TenantContext $tenant): StreamedResponse
    {
        return $tenant->run($condominium, fn (): StreamedResponse => LostFoundPhotos::stream(
            LostFoundPost::query()->where('status', '<>', LostFoundStatus::Removed)->findOrFail($post),
        ));
    }
}
