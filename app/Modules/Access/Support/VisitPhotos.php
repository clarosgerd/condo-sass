<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Models\VisitPhoto;
use SplFileInfo;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FV1 (ACC-16): las fotos de las visitas, en la carpeta visits del condominio (ver PrivatePhotos).
 */
final class VisitPhotos
{
    /** Hasta dos por visita: por ejemplo, la persona y la placa. */
    public const int MAX_PER_VISIT = 2;

    public const string MIMES = PrivatePhotos::MIMES;

    public const int MAX_KB = PrivatePhotos::MAX_KB;

    private const string FOLDER = 'visits';

    public static function store(SplFileInfo $photo, string $extension, int $condominiumId): string
    {
        return PrivatePhotos::store($photo, $extension, $condominiumId, self::FOLDER);
    }

    public static function delete(?string $path): void
    {
        PrivatePhotos::delete($path);
    }

    public static function stream(VisitPhoto $photo): StreamedResponse
    {
        return PrivatePhotos::stream($photo->path);
    }
}
