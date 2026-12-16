<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Database\Factories\OrganizationFactory;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * La administradora: el cliente del SaaS. Agrupa condominios y no pertenece a ninguno, por eso no
 * usa el scope de condominio.
 *
 * @property int $id
 * @property string $name
 * @property string $country
 * @property string|null $plan
 * @property OrganizationStatus $status
 * @property string|null $contact_email
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use Audited, HasFactory;

    /** El estado no es asignable en masa: cambia solo con SuspendOrganization / ActivateOrganization. */
    protected $fillable = ['name', 'country', 'plan', 'contact_email'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active', 'country' => 'BO'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => OrganizationStatus::class];
    }

    /**
     * @return HasMany<Condominium, $this>
     */
    public function condominiums(): HasMany
    {
        return $this->hasMany(Condominium::class);
    }

    public function isActive(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }

    protected static function newFactory(): OrganizationFactory
    {
        return OrganizationFactory::new();
    }

    public function auditType(): string
    {
        return __('Administradora');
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
