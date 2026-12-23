<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @internal PE1: fotos y documentos del personal, en el disco privado y en la carpeta de la
 * administradora. Se sirven solo con permiso.
 */
final class StaffFiles
{
    public const string DISK = 'local';

    public const string PHOTO_MIMES = 'jpg,jpeg,png,webp';

    public const string DOCUMENT_MIMES = 'pdf,jpg,jpeg,png,webp';

    public const int PHOTO_MAX_KB = 5120;

    public const int DOCUMENT_MAX_KB = 10240;

    public static function store(SplFileInfo $file, string $extension, int $organizationId, string $field): string
    {
        $path = "organizations/{$organizationId}/staff/".Str::uuid().'.'.$extension;
        $stream = fopen($file->getPathname(), 'r');

        if ($stream === false || ! Storage::disk(self::DISK)->writeStream($path, $stream)) {
            throw ValidationException::withMessages([$field => __('No se pudo guardar el archivo.')]);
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

    public static function show(?string $path): StreamedResponse
    {
        abort_if($path === null || ! Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600']);
    }

    public static function download(string $path, string $name): StreamedResponse
    {
        abort_unless(Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->download($path, $name, ['X-Content-Type-Options' => 'nosniff']);
    }
}
