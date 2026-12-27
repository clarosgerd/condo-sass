<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Database\Factories\PlanFactory;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * D8: plan de la plataforma. El tope cuenta viviendas facturables (ver `OrganizationUsage`).
 * Superarlo no bloquea nada: el panel y la administradora ven un aviso.
 *
 * @property int $id
 * @property string $name
 * @property int|null $max_units
 * @property int|null $monthly_price
 * @property int $usage_rate PL2: puntos básicos de la cuota ordinaria emitida (300 = 3 %)
 * @property string $currency
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $organizations_count
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use Audited, HasFactory;

    protected $fillable = ['name', 'max_units', 'monthly_price', 'currency', 'is_active', 'usage_rate'];

    /** @var array<string, mixed> */
    protected $attributes = ['usage_rate' => 300];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['max_units' => 'integer', 'monthly_price' => 'integer', 'is_active' => 'boolean', 'usage_rate' => 'integer'];
    }

    /**
     * @return HasMany<Organization, $this>
     */
    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }

    /** Si `$units` viviendas facturables superan el tope del plan. */
    public function isExceededBy(int $units): bool
    {
        return $this->max_units !== null && $units > $this->max_units;
    }

    protected static function newFactory(): PlanFactory
    {
        return PlanFactory::new();
    }

    public function auditType(): string
    {
        return __('Plan');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    /** Es de la plataforma: no pertenece a ningún condominio. */
    public function auditCondominiumId(): ?int
    {
        return null;
    }
}
