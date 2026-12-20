<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @internal X3: los comprobantes del plan, en el disco privado y con un nombre propio. Se bajan solo
 * con permiso.
 */
final class SubscriptionReceiptFiles
{
    public const string DISK = 'local';

    public const int MAX_KB = 5120;

    public static function store(SplFileInfo $file, string $name, int $organizationId): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'bin';
        $path = "subscription-receipts/{$organizationId}/".Str::uuid().'.'.$extension;
        $stream = fopen($file->getPathname(), 'r');

        if ($stream === false || ! Storage::disk(self::DISK)->writeStream($path, $stream)) {
            throw ValidationException::withMessages(['receipt' => __('No se pudo guardar el comprobante.')]);
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        return $path;
    }

    public static function delete(string $path): void
    {
        Storage::disk(self::DISK)->delete($path);
    }

    public static function download(string $path, string $name): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, $name);
    }
}
