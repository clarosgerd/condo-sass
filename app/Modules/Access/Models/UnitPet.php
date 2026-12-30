<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Modules\Access\Enums\PetSpecies;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PV1 (ACC-20): una mascota de una vivienda. La vivienda es de Tenancy: se guarda el id.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $unit_id
 * @property string $name
 * @property PetSpecies $species
 * @property string|null $description
 * @property string|null $photo_path
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class UnitPet extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['unit_id', 'name', 'species', 'description'];

    protected function casts(): array
    {
        return ['species' => PetSpecies::class];
    }

    public function auditType(): string
    {
        return __('Mascota');
    }

    public function auditLabel(): string
    {
        return $this->name.' ('.$this->species->label().')';
    }
}
