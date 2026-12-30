<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Models\LostFoundPost;
use SplFileInfo;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * LF1 (ACC-19): la foto de un aviso, en la carpeta lost-found del condominio (ver PrivatePhotos).
 */
final class LostFoundPhotos
{
    public const string DISK = PrivatePhotos::DISK;

    public const string MIMES = PrivatePhotos::MIMES;

    public const int MAX_KB = PrivatePhotos::MAX_KB;

    private const string FOLDER = 'lost-found';

    public static function store(SplFileInfo $photo, string $extension, int $condominiumId): string
    {
        return PrivatePhotos::store($photo, $extension, $condominiumId, self::FOLDER);
    }

    /** PV1: la foto de la mascota, copiada para el aviso. */
    public static function copy(string $from, int $condominiumId): ?string
    {
        return PrivatePhotos::copy($from, $condominiumId, self::FOLDER);
    }

    public static function delete(?string $path): void
    {
        PrivatePhotos::delete($path);
    }

    public static function stream(LostFoundPost $post): StreamedResponse
    {
        return PrivatePhotos::stream($post->photo_path);
    }
}
