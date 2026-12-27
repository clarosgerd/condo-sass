<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Modules\Access\Enums\VisitPhotoKind;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * FV1 (ACC-16): una foto de una visita, en el disco privado (VisitPhotos). Se borra sola al pasar
 * el plazo del condominio (PurgeVisitPhotos).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $visit_id
 * @property VisitPhotoKind $kind
 * @property string $path
 * @property int|null $taken_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Visit $visit
 */
final class VisitPhoto extends Model
{
    use BelongsToCondominium;

    protected $fillable = ['visit_id', 'kind', 'path', 'taken_by'];

    protected function casts(): array
    {
        return ['kind' => VisitPhotoKind::class];
    }

    /**
     * @return BelongsTo<Visit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
