<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * @internal S1: los archivos de las tareas, en el disco privado (`local`), con un nombre propio por
 * condominio. Se ven solo por una ruta con permiso.
 */
final class TaskFiles
{
    public const string DISK = 'local';

    /** Los que el navegador puede mostrar; los demás se descargan. */
    public const array INLINE = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /**
     * @return array{file_path: string, mime_type: string, file_size: int}
     */
    public static function store(SplFileInfo $file, string $name, int $condominiumId): array
    {
        $disk = Storage::disk(self::DISK);
        $path = 'tasks/'.$condominiumId.'/'.Str::uuid().'.'.(strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'bin');
        $stream = fopen($file->getPathname(), 'r');

        if ($stream === false || ! $disk->writeStream($path, $stream)) {
            throw ValidationException::withMessages(['file' => __('No se pudo guardar el archivo.')]);
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        return ['file_path' => $path, 'mime_type' => mb_substr($disk->mimeType($path) ?: 'application/octet-stream', 0, 100), 'file_size' => $disk->size($path)];
    }

    /**
     * @param  string|list<string>  $paths
     */
    public static function delete(string|array $paths): void
    {
        Storage::disk(self::DISK)->delete($paths);
    }
}
