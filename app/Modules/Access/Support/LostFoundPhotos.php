<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Models\LostFoundPost;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * LF1 (ACC-19): la foto de un aviso, en el disco privado y en la carpeta del condominio. Se sirve
 * solo con permiso (en la app, por URL firmada).
 */
final class LostFoundPhotos
{
    public const string DISK = 'local';

    public const string MIMES = 'jpg,jpeg,png,webp';

    public const int MAX_KB = 5120;

    public static function store(SplFileInfo $photo, string $extension, int $condominiumId): string
    {
        $path = "condominiums/{$condominiumId}/lost-found/".Str::uuid().'.'.$extension;
        $stream = fopen($photo->getPathname(), 'r');

        if ($stream === false || ! Storage::disk(self::DISK)->writeStream($path, $stream)) {
            throw ValidationException::withMessages(['photo' => __('No se pudo guardar la foto.')]);
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public static function stream(LostFoundPost $post): StreamedResponse
    {
        abort_if($post->photo_path === null || ! Storage::disk(self::DISK)->exists($post->photo_path), 404);

        return Storage::disk(self::DISK)->response(
            $post->photo_path,
            null,
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600'],
        );
    }
}
