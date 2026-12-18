<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\RestrictedPerson;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * L1 (ACC-04): alta o cambio de una persona restringida. Los datos llegan validados; el índice
 * único de la tabla cubre la carrera de dos altas iguales a la vez.
 */
final class SaveRestrictedPerson
{
    /**
     * @param  array{document: string, name: string|null, reason: string, unit_id: int|null, is_active: bool}  $data
     */
    public function handle(?RestrictedPerson $person, array $data, ?int $userId): RestrictedPerson
    {
        try {
            return DB::transaction(function () use ($person, $data, $userId): RestrictedPerson {
                if ($person === null) {
                    return RestrictedPerson::query()->create([...$data, 'created_by' => $userId]);
                }

                $person->update($data);

                return $person;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['document' => __('Ese CI ya está restringido con el mismo alcance.')]);
        }
    }
}
