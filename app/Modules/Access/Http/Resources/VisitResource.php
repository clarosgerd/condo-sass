<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Resources;

use App\Modules\Access\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * M3: una visita para la app del guardia.
 *
 * @mixin Visit
 */
final class VisitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'type' => $this->type->value,
            'document' => $this->document,
            'name' => $this->name,
            'plate' => $this->plate,
            'unit_id' => $this->unit_id,
            'access_point_id' => $this->access_point_id,
            'entered_at' => $this->entered_at->toIso8601String(),
            'exited_at' => $this->exited_at?->toIso8601String(),
            'notes' => $this->notes,
            'source' => $this->source,
            // P2: es una visita frecuente de esa unidad, y si vino fuera de su día u horario.
            'frequent' => $this->authorized_visitor_id !== null,
            'off_schedule' => $this->off_schedule,
            // La alerta: coincidió con una persona restringida (null si no).
            'restriction' => $this->restriction === null ? null : [
                'name' => $this->restriction->name,
                'reason' => $this->restriction->reason,
            ],
        ];
    }
}
