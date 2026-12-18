<?php

declare(strict_types=1);

namespace App\Modules\Exports\Support;

use App\Shared\Export\ExportFormat;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @internal J1: archivos de las exportaciones de la cola, en el disco privado (`local`).
 */
final class ExportFiles
{
    public const string DISK = 'local';

    public static function path(int $condominiumId, ExportFormat $format): string
    {
        return 'exports/'.$condominiumId.'/'.Str::uuid().'.'.$format->value;
    }

    /** "abonos-2026-12-18.xlsx" */
    public static function name(string $title, ExportFormat $format): string
    {
        return Str::slug($title).'-'.now()->format('Y-m-d').'.'.$format->value;
    }

    public static function absolute(string $path): string
    {
        $disk = Storage::disk(self::DISK);
        $directory = dirname($path);

        if (! $disk->exists($directory)) {
            $disk->makeDirectory($directory);
        }

        return $disk->path($path);
    }

    public static function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
