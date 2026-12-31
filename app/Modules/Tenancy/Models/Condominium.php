<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Database\Factories\CondominiumFactory;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * El condominio ES el tenant: no usa BelongsToCondominium.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $country
 * @property string $currency
 * @property string $timezone
 * @property string $unit_label
 * @property string|null $address
 * @property string|null $city SC1: el departamento (App\Shared\Geography\Department), o null si no se eligió
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 */
class Condominium extends Model
{
    /** @use HasFactory<CondominiumFactory> */
    use Audited, HasFactory;

    /** Monedas aceptadas; BOB por defecto (C2). */
    public const array CURRENCIES = ['BOB', 'USD'];

    /** Cómo se llama la unidad en la interfaz de cada condominio. */
    public const array UNIT_LABELS = ['vivienda', 'departamento', 'casa', 'local', 'oficina', 'lote'];

    // Explícito: la pluralización automática de "condominium" es ambigua.
    protected $table = 'condominiums';

    /** @var array<string, mixed> */
    protected $attributes = [
        'country' => 'BO', 'currency' => 'BOB', 'timezone' => 'America/La_Paz', 'unit_label' => 'vivienda',
    ];

    protected $fillable = [
        'organization_id', 'name', 'country', 'currency', 'timezone', 'unit_label', 'address', 'city', 'settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** "vivienda" → "viviendas", "local" → "locales". */
    public function unitLabelPlural(): string
    {
        return preg_match('/[aeiou]$/u', $this->unit_label) === 1 ? $this->unit_label.'s' : $this->unit_label.'es';
    }

    protected static function newFactory(): CondominiumFactory
    {
        return CondominiumFactory::new();
    }

    public function auditType(): string
    {
        return __('Condominio');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    /**
     * Sus cambios se ven en su propia auditoría. La baja queda en la de la plataforma: el
     * condominio ya no existe (y su auditoría se borra con él).
     */
    public function auditCondominiumId(): ?int
    {
        return $this->exists ? $this->id : null;
    }
}
