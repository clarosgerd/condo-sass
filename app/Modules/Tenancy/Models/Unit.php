<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Database\Factories\UnitFactory;
use App\Modules\Tenancy\Enums\UnitType;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Vivienda / unidad. En la interfaz se muestra con la etiqueta configurable del condominio
 * (vivienda, departamento, local). La unidad "Administración" es de tipo administration.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $code
 * @property string|null $block
 * @property string|null $floor
 * @property UnitType $type
 * @property string|null $aliquot
 * @property string|null $area_m2
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $residents_count
 */
class Unit extends Model
{
    use Audited, BelongsToCondominium;

    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    // condominium_id NO va en $fillable a propósito.
    protected $fillable = ['code', 'block', 'floor', 'type', 'aliquot', 'area_m2', 'is_active'];

    /** @var array<string, mixed> */
    protected $attributes = ['type' => 'dwelling', 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => UnitType::class,
            'aliquot' => 'decimal:5',
            'area_m2' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Condominium, $this>
     */
    public function condominium(): BelongsTo
    {
        return $this->belongsTo(Condominium::class);
    }

    /**
     * @return HasMany<UnitResident, $this>
     */
    public function residents(): HasMany
    {
        return $this->hasMany(UnitResident::class);
    }

    public function isAdministration(): bool
    {
        return $this->type === UnitType::Administration;
    }

    protected static function newFactory(): UnitFactory
    {
        return UnitFactory::new();
    }

    public function auditType(): string
    {
        return __('Unidad');
    }

    public function auditLabel(): string
    {
        return $this->code;
    }
}
