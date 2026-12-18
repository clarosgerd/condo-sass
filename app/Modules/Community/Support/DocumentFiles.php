<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * @internal I3: los archivos de los documentos, en el disco privado (`local`), nunca en el público.
 * Se guardan con un nombre propio por condominio y se bajan solo por una ruta con permiso (o una URL
 * firmada que da la API después de verificarlo).
 */
final class DocumentFiles
{
    public const string DISK = 'local';

    /**
     * Guarda el archivo y devuelve su ruta, tipo y tamaño.
     *
     * @return array{path: string, mime_type: string, size: int}
     */
    public static function store(SplFileInfo $file, string $name, int $condominiumId): array
    {
        $disk = Storage::disk(self::DISK);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'bin';
        $path = 'documents/'.$condominiumId.'/'.Str::uuid().'.'.$extension;
        $stream = fopen($file->getPathname(), 'r');

        if ($stream === false || ! $disk->writeStream($path, $stream)) {
            throw ValidationException::withMessages(['file' => __('No se pudo guardar el archivo.')]);
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        return ['path' => $path, 'mime_type' => $disk->mimeType($path) ?: 'application/octet-stream', 'size' => ($file->getSize() ?: $disk->size($path))];
    }

    public static function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
