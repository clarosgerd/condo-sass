<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\SupplierCategory;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * EG1 (ACC-21): un proveedor del condominio (empresa de limpieza, electricista, la distribuidora
 * de luz). Con egresos no se borra: se desactiva y deja de ofrecerse al registrar uno. SD1: los
 * recomendados (activos) los ven los residentes, sin NIT, correo, notas internas ni egresos.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $name
 * @property string|null $nit
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $notes
 * @property bool $is_active
 * @property SupplierCategory|null $category
 * @property bool $recommended
 * @property string|null $public_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Supplier extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['name', 'nit', 'contact_name', 'phone', 'email', 'notes', 'is_active', 'category', 'recommended', 'public_note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'category' => SupplierCategory::class, 'recommended' => 'boolean'];
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function auditType(): string
    {
        return __('Proveedor');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
