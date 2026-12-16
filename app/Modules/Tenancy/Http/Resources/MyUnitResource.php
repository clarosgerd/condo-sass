<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Resources;

use App\Modules\Tenancy\Models\UnitResident;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * D4: una vivienda del usuario en el condominio activo, con su relación con ella.
 *
 * @mixin UnitResident
 */
final class MyUnitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->unit->id,
            'code' => $this->unit->code,
            'block' => $this->unit->block,
            'floor' => $this->unit->floor,
            'type' => ['value' => $this->unit->type->value, 'label' => $this->unit->type->label()],
            'relation' => ['value' => $this->relation->value, 'label' => $this->relation->label()],
            'is_primary' => $this->is_primary,
            'is_billing_contact' => $this->is_billing_contact,
            'since' => $this->since?->toDateString(),
        ];
    }
}
