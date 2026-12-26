<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Support\PrivatePhotos;
use Illuminate\Support\Facades\DB;

/**
 * PV1 (ACC-20): borra una mascota y su foto. Un aviso de perdidos que se hizo con ella guarda su
 * propia copia de la foto.
 */
final class RemovePet
{
    public function handle(UnitPet $pet): void
    {
        DB::transaction(function () use ($pet): void {
            $path = $pet->photo_path;
            $pet->delete();
            DB::afterCommit(fn () => PrivatePhotos::delete($path));
        });
    }
}
