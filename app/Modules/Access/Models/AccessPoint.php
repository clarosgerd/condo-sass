<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * K1 (ACC-01): un punto de acceso del condominio (General, Vehicular…). Las visitas se registran
 * en uno. No se borra: se desactiva.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $name
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class AccessPoint extends Model
{
    use Audited, BelongsToCondominium;

    /** El que recibe cada condominio al crearse. */
    public const string DEFAULT_NAME = 'General';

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
        return __('Punto de acceso');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
