<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * K2 (ACC-02): registra un ingreso con la hora del servidor. Idempotente por client_uuid: si el
 * guardia toca dos veces o la red reintenta, devuelve la visita que ya existe.
 *
 * L1 (ACC-04): si el CI coincide con una persona restringida, se registra igual (el guardia ya la
 * dejó pasar o no) y la visita queda marcada con la restricción.
 *
 * Los datos llegan validados (vivienda y punto de acceso activos del condominio activo).
 */
final class RegisterVisit
{
    /**
     * @param  array{client_uuid: string, type: string, name?: string|null, document?: string|null, plate?: string|null, unit_id?: int|null, access_point_id: int, notes?: string|null}  $data
     * @return array{visit: Visit, created: bool}
     */
    public function handle(array $data, ?int $registeredBy): array
    {
        $existing = Visit::query()->where('client_uuid', $data['client_uuid'])->first();

        if ($existing !== null) {
            return ['visit' => $existing, 'created' => false];
        }

        try {
            // Savepoint: si otro pedido con el mismo uuid ganó la carrera, la transacción de afuera sigue viva.
            $visit = DB::transaction(fn () => Visit::query()->create([
                ...$data,
                'restricted_person_id' => $this->restriction($data['document'] ?? null, $data['unit_id'] ?? null),
                'entered_at' => now(),
                'registered_by' => $registeredBy,
            ]));
        } catch (UniqueConstraintViolationException) {
            $existing = Visit::query()->where('client_uuid', $data['client_uuid'])->first();

            if ($existing === null) {
                // El uuid es de otro condominio: no se revela nada, se pide uno nuevo.
                throw ValidationException::withMessages(['client_uuid' => __('El registro no es válido. Volvé a cargar la página.')]);
            }

            return ['visit' => $existing, 'created' => false];
        }

        return ['visit' => $visit, 'created' => true];
    }

    /** La restricción que alcanza a la visita: primero la de su vivienda, después la de todo el condominio. */
    private function restriction(?string $document, ?int $unitId): ?int
    {
        if ($document === null) {
            return null;
        }

        return RestrictedPerson::query()->matching($document, $unitId)
            ->orderByRaw('unit_id IS NULL')->orderBy('id')->value('id');
    }
}
