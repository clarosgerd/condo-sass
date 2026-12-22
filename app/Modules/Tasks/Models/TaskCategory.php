<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Models;

use App\Modules\Tasks\Enums\CategoryKind;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * R1: una categoría de tareas. No se borra: se desactiva.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $name
 * @property CategoryKind $kind
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class TaskCategory extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['name', 'kind', 'is_active'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => CategoryKind::class, 'is_active' => 'boolean'];
    }

    public function auditType(): string
    {
        return __('Categoría de tareas');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
