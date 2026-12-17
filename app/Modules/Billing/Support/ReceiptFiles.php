<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * @internal G1, G3: comprobantes de pago en el disco privado. Se guardan con un nombre propio (el
 * original solo se muestra) y se bajan solo con permiso. Llegan como archivo común, no como subida
 * HTTP, así las acciones sirven igual para la web y la API.
 */
final class ReceiptFiles
{
    public const string DISK = 'local';

    /** Guarda el archivo en la carpeta y devuelve su ruta en el disco. */
    public static function store(SplFileInfo $file, string $name, string $folder): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'bin';
        $path = $folder.'/'.Str::uuid().'.'.$extension;
        $stream = fopen($file->getPathname(), 'r');

        if ($stream === false || ! Storage::disk(self::DISK)->writeStream($path, $stream)) {
            throw ValidationException::withMessages(['receipt' => __('No se pudo guardar el comprobante.')]);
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

    /** El archivo guardado, para pasarlo a otra acción (p. ej. de la solicitud al abono). */
    public static function file(string $path): SplFileInfo
    {
        return new SplFileInfo(Storage::disk(self::DISK)->path($path));
    }
}
