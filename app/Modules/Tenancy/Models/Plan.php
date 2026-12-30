<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Database\Factories\PlanFactory;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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
 * @property int|null $min_units SP1: desde cuántas viviendas corresponde; solo informa
 * @property int|null $monthly_price
 * @property int|null $unit_price SP1: precio por vivienda facturable al mes, en centavos
 * @property int $usage_rate PL2/SP1: puntos básicos de lo recaudado (100–300: de 1 % a 3 %)
 * @property list<string> $features SP1: funciones del plan (`Plan::FEATURES`)
 * @property bool $is_demo SP1: el plan de la administradora Demo, sin cobro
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

    /** SP4: lecturas y cobro de servicios (luz, agua, gas y otros). */
    public const string UTILITIES = 'utilities';

    /** @var array<string, string> funciones que puede traer un plan, con su nombre para la pantalla */
    public const array FEATURES = [self::UTILITIES => 'Servicios: lecturas de luz, agua y gas'];

    protected $fillable = ['name', 'max_units', 'min_units', 'monthly_price', 'unit_price', 'currency', 'is_active', 'usage_rate', 'features'];

    /** @var array<string, mixed> */
    protected $attributes = ['usage_rate' => 300, 'features' => '[]', 'is_demo' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_units' => 'integer', 'min_units' => 'integer', 'monthly_price' => 'integer', 'unit_price' => 'integer',
            'is_active' => 'boolean', 'usage_rate' => 'integer', 'features' => 'array', 'is_demo' => 'boolean',
        ];
    }

    /**
     * SP1: los planes que una administradora puede elegir (registro y cambio de plan): activos, con
     * precio y que no son la Demo.
     *
     * @param  Builder<Plan>  $query
     */
    #[Scope]
    protected function offered(Builder $query): void
    {
        $query->where('is_active', true)->where('is_demo', false)->where('monthly_price', '>', 0);
    }

    /** SP4: si el plan trae la función. La Demo las trae todas, para mostrarlas. */
    public function hasFeature(string $feature): bool
    {
        return $this->is_demo || in_array($feature, $this->features, true);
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
