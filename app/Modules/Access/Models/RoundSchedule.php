<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * RD1 (ACC-17): una ronda con horario. De starts_at a ends_at (hora del condominio; si termina antes
 * de empezar, sigue al día siguiente), una vuelta cada every_minutes, los días elegidos (1 = lunes),
 * por los puntos de checkpoint_ids.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $name
 * @property string $starts_at "22:00:00"
 * @property string $ends_at "06:00:00"
 * @property int $every_minutes
 * @property list<int> $days
 * @property list<int> $checkpoint_ids
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class RoundSchedule extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['name', 'starts_at', 'ends_at', 'every_minutes', 'days', 'checkpoint_ids', 'is_active'];

    protected function casts(): array
    {
        return [
            'every_minutes' => 'integer',
            'days' => 'array',
            'checkpoint_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function auditType(): string
    {
        return __('Ronda');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
