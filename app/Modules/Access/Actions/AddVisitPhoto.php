<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\VisitPhotoKind;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitPhoto;
use App\Modules\Access\Support\VisitPhotos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * FV1 (ACC-16): agrega una foto a una visita, hasta dos. Con la visita bloqueada, dos teléfonos a la
 * vez no pasan del máximo. Si la fila no se guarda, el archivo se borra.
 */
final class AddVisitPhoto
{
    public function handle(Visit $visit, SplFileInfo $file, string $extension, VisitPhotoKind $kind, ?int $takenBy): VisitPhoto
    {
        $path = VisitPhotos::store($file, $extension, $visit->condominium_id);

        try {
            return DB::transaction(function () use ($visit, $path, $kind, $takenBy): VisitPhoto {
                Visit::query()->whereKey($visit->id)->lockForUpdate()->first();

                if (VisitPhoto::query()->where('visit_id', $visit->id)->count() >= VisitPhotos::MAX_PER_VISIT) {
                    throw ValidationException::withMessages(['photo' => __('La visita ya tiene :max fotos. Borrá una para agregar otra.', ['max' => VisitPhotos::MAX_PER_VISIT])]);
                }

                return VisitPhoto::query()->create([
                    'visit_id' => $visit->id,
                    'kind' => $kind,
                    'path' => $path,
                    'taken_by' => $takenBy,
                ]);
            });
        } catch (\Throwable $error) {
            VisitPhotos::delete($path);

            throw $error;
        }
    }
}
