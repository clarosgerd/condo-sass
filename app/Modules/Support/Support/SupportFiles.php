<?php

declare(strict_types=1);

namespace App\Modules\Support\Support;

use App\Modules\Support\Models\SupportAttachment;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @internal SP1 (PLT-08): las capturas de los pedidos, en el disco privado con un nombre propio. Se bajan
 * solo con permiso sobre el pedido.
 */
final class SupportFiles
{
    public const string DISK = 'local';

    public const int MAX_FILES = 3;

    public const int MAX_KB = 5120;

    public const string MIMES = 'jpg,jpeg,png,webp,pdf';

    /**
     * @param  array{file: SplFileInfo, name: string, mime: string}  $upload
     * @return array{path: string, name: string, mime: string, size: int}
     */
    public static function store(array $upload, int $organizationId): array
    {
        $name = Str::limit(trim($upload['name']) ?: 'adjunto', 190, '');
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'bin';
        $path = "support/{$organizationId}/".Str::uuid().'.'.$extension;
        $stream = fopen($upload['file']->getPathname(), 'r');

        if ($stream === false || ! Storage::disk(self::DISK)->writeStream($path, $stream)) {
            throw ValidationException::withMessages(['attachments' => __('No se pudo guardar el adjunto.')]);
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        return ['path' => $path, 'name' => $name, 'mime' => Str::limit($upload['mime'], 100, ''), 'size' => (int) $upload['file']->getSize()];
    }

    /**
     * @param  list<string>  $paths
     */
    public static function delete(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }

    public static function download(SupportAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->name);
    }
}
