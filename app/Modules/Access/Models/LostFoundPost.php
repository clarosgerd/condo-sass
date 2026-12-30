<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Models\User;
use App\Modules\Access\Enums\LostFoundKind;
use App\Modules\Access\Enums\LostFoundStatus;
use App\Modules\Access\Enums\LostFoundSubject;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * LF1 (ACC-19): un aviso de perdidos y encontrados. La vivienda es de Tenancy: se guarda el id.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int|null $user_id
 * @property LostFoundKind $kind
 * @property LostFoundSubject $subject
 * @property string $title
 * @property string|null $description
 * @property string|null $place
 * @property int|null $unit_id
 * @property bool $show_unit
 * @property string|null $photo_path
 * @property LostFoundStatus $status
 * @property Carbon|null $resolved_at
 * @property int|null $resolved_by
 * @property string|null $resolution
 * @property Carbon|null $removed_at
 * @property int|null $removed_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class LostFoundPost extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['user_id', 'kind', 'subject', 'title', 'description', 'place', 'unit_id', 'show_unit'];

    protected $attributes = ['status' => 'open', 'show_unit' => false];

    protected function casts(): array
    {
        return [
            'kind' => LostFoundKind::class,
            'subject' => LostFoundSubject::class,
            'status' => LostFoundStatus::class,
            'show_unit' => 'boolean',
            'resolved_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function auditType(): string
    {
        return __('Perdidos y encontrados');
    }

    public function auditLabel(): string
    {
        return $this->kind->label().': '.$this->title;
    }
}
