<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Models\User;
use App\Modules\Community\Enums\AnnouncementAudience;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * I2 (COM-01): un comunicado del condominio. Borrador hasta que se publica.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $title
 * @property string $body texto plano; los saltos de línea se respetan
 * @property AnnouncementAudience $audience
 * @property string|null $audience_value el bloque o el rol
 * @property Carbon|null $published_at
 * @property int|null $author_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $author
 */
class Announcement extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['title', 'body', 'audience', 'audience_value', 'author_id'];

    protected function casts(): array
    {
        return [
            'audience' => AnnouncementAudience::class,
            'published_at' => 'datetime',
        ];
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /** "Todos", "Bloque A" o "Propietario". */
    public function audienceLabel(): string
    {
        return match ($this->audience) {
            AnnouncementAudience::All => __('Todos'),
            AnnouncementAudience::Block => __('Bloque :block', ['block' => $this->audience_value]),
            AnnouncementAudience::Role => CondominiumRole::tryFrom((string) $this->audience_value)?->label() ?? (string) $this->audience_value,
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return HasMany<AnnouncementRead, $this>
     */
    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    public function auditType(): string
    {
        return __('Comunicado');
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
