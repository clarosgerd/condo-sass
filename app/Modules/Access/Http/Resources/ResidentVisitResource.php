<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Resources;

use App\Modules\Access\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Q2: una visita para el residente. Sin CI, placa ni observaciones: son de portería.
 *
 * @mixin Visit
 */
final class ResidentVisitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'unit_id' => $this->unit_id,
            'type' => $this->type->value,
            // null si portería anotó solo el CI.
            'name' => $this->name,
            'access_point' => $this->accessPoint->name,
            'entered_at' => $this->entered_at->toIso8601String(),
            // null si sigue adentro.
            'exited_at' => $this->exited_at?->toIso8601String(),
            'off_schedule' => $this->off_schedule,
        ];
    }
}
