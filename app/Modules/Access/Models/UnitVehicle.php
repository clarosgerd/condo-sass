<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Modules\Access\Enums\VehicleKind;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PV1 (ACC-20): un vehículo de una vivienda. La placa es única en el condominio y se guarda como en
 * las visitas: mayúsculas, sin espacios.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $unit_id
 * @property string $plate
 * @property VehicleKind $kind
 * @property string|null $description
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class UnitVehicle extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['unit_id', 'plate', 'kind', 'description'];

    protected function casts(): array
    {
        return ['kind' => VehicleKind::class];
    }

    public function auditType(): string
    {
        return __('Vehículo');
    }

    public function auditLabel(): string
    {
        return $this->plate.($this->description === null ? '' : ' · '.$this->description);
    }
}
