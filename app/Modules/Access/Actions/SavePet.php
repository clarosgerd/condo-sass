<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Models\User;
use App\Modules\Access\Enums\PetSpecies;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Support\HouseholdUnits;
use App\Modules\Access\Support\PrivatePhotos;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use SplFileInfo;
use Throwable;

/**
 * PV1 (ACC-20): carga o corrige una mascota, con foto si la hay. La vivienda tiene que ser una que el
 * usuario puede cargar (HouseholdUnits). La foto anterior se borra si se reemplaza o se saca.
 */
final class SavePet
{
    public const string FOLDER = 'pets';

    public function __construct(
        private readonly HouseholdUnits $units,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array{unit_id: int|null, name: string, species: PetSpecies, description: string|null, remove_photo: bool}  $data
     */
    public function handle(User $user, ?UnitPet $pet, array $data, ?SplFileInfo $photo = null, string $extension = 'jpg'): UnitPet
    {
        $unitId = $this->units->check($user, $data['unit_id'] ?? $pet?->unit_id);
        $stored = $photo === null ? null : PrivatePhotos::store($photo, $extension, $this->tenant->idOrFail(), self::FOLDER);

        try {
            return DB::transaction(function () use ($user, $pet, $data, $unitId, $stored): UnitPet {
                $pet ??= new UnitPet;
                $previous = $pet->photo_path;
                $pet->fill(['unit_id' => $unitId, 'name' => $data['name'], 'species' => $data['species'], 'description' => $data['description']]);
                $pet->created_by ??= $user->id;

                if ($stored !== null || $data['remove_photo']) {
                    $pet->photo_path = $stored;
                    DB::afterCommit(fn () => PrivatePhotos::delete($previous));
                }

                $pet->save();

                return $pet;
            });
        } catch (Throwable $exception) {
            PrivatePhotos::delete($stored);

            throw $exception;
        }
    }
}
