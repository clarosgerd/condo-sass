<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * LF1 y PV1: fotos de Access en el disco privado, en una carpeta del condominio. Se sirven solo con
 * permiso (en la app, por URL firmada).
 */
final class PrivatePhotos
{
    public const string DISK = 'local';

    public const string MIMES = 'jpg,jpeg,png,webp';

    public const int MAX_KB = 5120;

    public static function store(SplFileInfo $photo, string $extension, int $condominiumId, string $folder): string
    {
        $path = self::path($condominiumId, $folder, $extension);
        $stream = fopen($photo->getPathname(), 'r');

        if ($stream === false || ! Storage::disk(self::DISK)->writeStream($path, $stream)) {
            throw ValidationException::withMessages(['photo' => __('No se pudo guardar la foto.')]);
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        return $path;
    }

    /** Una copia en otra carpeta, para que cada registro borre la suya. Null si no está. */
    public static function copy(string $from, int $condominiumId, string $folder): ?string
    {
        $disk = Storage::disk(self::DISK);

        if (! $disk->exists($from)) {
            return null;
        }

        $path = self::path($condominiumId, $folder, pathinfo($from, PATHINFO_EXTENSION) ?: 'jpg');

        return $disk->copy($from, $path) ? $path : null;
    }

    public static function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public static function stream(?string $path): StreamedResponse
    {
        abort_if($path === null || ! Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->response(
            $path,
            null,
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600'],
        );
    }

    private static function path(int $condominiumId, string $folder, string $extension): string
    {
        return "condominiums/{$condominiumId}/{$folder}/".Str::uuid().'.'.$extension;
    }
}
