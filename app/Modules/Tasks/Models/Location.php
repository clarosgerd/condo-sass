<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * R1: un lugar del condominio (pasillos, parqueo…). Es el mismo catálogo que van a usar las
 * reservas. No se borra: se desactiva.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $name
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Location extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['name', 'is_active'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function auditType(): string
    {
        return __('Ubicación');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
