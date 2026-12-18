<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * L1 (ACC-04): una persona con ingreso restringido, por CI, en todo el condominio o para una
 * vivienda. No se borra: se desactiva.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $document CI, en mayúsculas y sin espacios
 * @property string|null $name
 * @property string $reason
 * @property int|null $unit_id null: todo el condominio
 * @property bool $is_active
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class RestrictedPerson extends Model
{
    use Audited, BelongsToCondominium;

    protected $table = 'restricted_persons';

    protected $fillable = ['document', 'name', 'reason', 'unit_id', 'is_active', 'created_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Las activas que alcanzan a una visita con ese CI y esa vivienda: las de todo el condominio y
     * las de esa vivienda.
     *
     * @param  Builder<RestrictedPerson>  $query
     */
    public function scopeMatching(Builder $query, string $document, ?int $unitId): void
    {
        $query->where('is_active', true)->where('document', $document)
            ->where(fn (Builder $scope) => $scope->whereNull('unit_id')
                ->when($unitId !== null, fn (Builder $unit) => $unit->orWhere('unit_id', $unitId)));
    }

    public function auditType(): string
    {
        return __('Persona restringida');
    }

    public function auditLabel(): string
    {
        return $this->name ?? $this->document;
    }
}
