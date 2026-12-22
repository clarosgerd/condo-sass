<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use Carbon\CarbonInterface;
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
 * O1 (ACC-10): con una invitación, va a la unidad de quien invitó, completa lo que falte con los datos
 * de la invitación y gasta un uso en la misma transacción: si la visita no se guarda, no se gasta.
 *
 * P2 (ACC-11): sin invitación, si el CI es de una visita frecuente de esa unidad queda anotada, y si
 * vino fuera de su día u horario también. Nunca bloquea; una pausada entra como cualquier visita.
 *
 * Z1 (ACC-14): con `$at`, la hora en que ocurrió según el teléfono (registro sin conexión): vale
 * para la bitácora y queda también en device_entered_at.
 *
 * Los datos llegan validados (vivienda y punto de acceso activos del condominio activo).
 */
final class RegisterVisit
{
    public function __construct(
        private readonly FindVisitInvitation $invitations,
        private readonly FindAuthorizedVisitors $frequent,
    ) {}

    /**
     * @param  array{client_uuid: string, type: string, name?: string|null, document?: string|null, plate?: string|null, unit_id?: int|null, access_point_id: int, notes?: string|null, invitation?: string|null}  $data
     * @return array{visit: Visit, created: bool}
     */
    public function handle(array $data, ?int $registeredBy, ?CarbonInterface $at = null): array
    {
        $existing = Visit::query()->where('client_uuid', $data['client_uuid'])->first();

        if ($existing !== null) {
            return ['visit' => $existing, 'created' => false];
        }

        try {
            // Savepoint: si otro pedido con el mismo uuid ganó la carrera, la transacción de afuera sigue viva.
            $visit = DB::transaction(function () use ($data, $registeredBy, $at): Visit {
                $data = $this->applyInvitation($data);

                return Visit::query()->create([
                    ...$data,
                    ...$this->frequent($data),
                    'restricted_person_id' => $this->restriction($data['document'] ?? null, $data['unit_id'] ?? null),
                    'entered_at' => $at ?? now(),
                    'device_entered_at' => $at,
                    'registered_by' => $registeredBy,
                ]);
            });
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

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyInvitation(array $data): array
    {
        $presented = $data['invitation'] ?? null;
        unset($data['invitation']);

        if ($presented === null) {
            return $data;
        }

        // Con la fila bloqueada, dos guardias a la vez no pasan del máximo de usos.
        $invitation = $this->invitations->handle((string) $presented, lock: true);
        $invitation->increment('uses');

        return [
            ...$data,
            'name' => $data['name'] ?? $invitation->name,
            'document' => $data['document'] ?? $invitation->document,
            'plate' => $data['plate'] ?? $invitation->plate,
            'unit_id' => $invitation->unit_id,
            'source' => 'invitation',
            'visit_invitation_id' => $invitation->id,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{authorized_visitor_id?: int, off_schedule?: bool}
     */
    private function frequent(array $data): array
    {
        if (isset($data['visit_invitation_id']) || ! isset($data['document'], $data['unit_id'])) {
            return [];
        }

        foreach ($this->frequent->handle((string) $data['document']) as ['visitor' => $visitor, 'status' => $status]) {
            if ($visitor->unit_id === $data['unit_id'] && $status !== 'paused') {
                return ['authorized_visitor_id' => $visitor->id, 'off_schedule' => $status === 'off_schedule'];
            }
        }

        return [];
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
