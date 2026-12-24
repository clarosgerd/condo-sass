<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\TreasuryKind;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\StatementFile;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * CO1 (CON-01): primer paso de la importación. Guarda el extracto en el disco privado, hasta que se
 * elijan las columnas, y devuelve con qué nombre quedó. Comprueba que se pueda leer. Lo que quedó
 * pendiente de días anteriores se borra.
 */
final class UploadStatementFile
{
    public function __construct(private readonly TenantContext $tenant) {}

    public static function folder(int $condominiumId): string
    {
        return 'statements/'.$condominiumId.'/pending';
    }

    /** `$name` es el nombre con que lo subieron: de ahí sale la extensión. */
    public function handle(Treasury $treasury, SplFileInfo $file, string $name): string
    {
        if ($treasury->kind !== TreasuryKind::Bank || ! $treasury->is_active) {
            throw ValidationException::withMessages(['file' => __('El extracto es de una cuenta bancaria activa.')]);
        }

        $disk = Storage::disk(ReceiptFiles::DISK);
        $folder = self::folder($this->tenant->idOrFail());

        foreach ($disk->files($folder) as $old) {
            if ($disk->lastModified($old) < now()->subDay()->getTimestamp()) {
                $disk->delete($old);
            }
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $extension = in_array($extension, ['xlsx', 'xls', 'csv'], true) ? $extension : 'xlsx';
        $token = Str::uuid()->toString().'.'.$extension;
        $disk->put($folder.'/'.$token, (string) file_get_contents($file->getPathname()));

        try {
            if (StatementFile::grid($folder.'/'.$token) === []) {
                throw ValidationException::withMessages(['file' => __('El archivo está vacío.')]);
            }
        } catch (ValidationException $e) {
            $disk->delete($folder.'/'.$token);

            throw $e;
        } catch (\Throwable) {
            $disk->delete($folder.'/'.$token);

            throw ValidationException::withMessages(['file' => __('No pudimos leer el archivo: tiene que ser un Excel (xlsx o xls) o un CSV.')]);
        }

        return $token;
    }
}
