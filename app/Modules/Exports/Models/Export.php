<?php

declare(strict_types=1);

namespace App\Modules\Exports\Models;

use App\Models\User;
use App\Modules\Exports\Enums\ExportStatus;
use App\Shared\Export\ExportFormat;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * J1: una exportación grande pedida a la cola.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $user_id
 * @property string $type
 * @property string $title
 * @property ExportFormat $format
 * @property array<string, mixed> $params
 * @property ExportStatus $status
 * @property int|null $rows
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $error
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class Export extends Model
{
    use BelongsToCondominium;

    /** Días que se guarda el archivo. */
    public const int KEEP_DAYS = 7;

    protected $fillable = ['user_id', 'type', 'title', 'format', 'params', 'status', 'rows', 'file_path', 'file_name', 'error', 'finished_at'];

    protected function casts(): array
    {
        return [
            'format' => ExportFormat::class,
            'params' => 'array',
            'status' => ExportStatus::class,
            'rows' => 'integer',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
