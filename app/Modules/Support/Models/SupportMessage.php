<?php

declare(strict_types=1);

namespace App\Modules\Support\Models;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SP1 (PLT-08): un mensaje del pedido, de la administradora o del soporte. No se edita ni se borra.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int|null $user_id
 * @property bool $from_platform
 * @property string $body
 * @property CarbonInterface $created_at
 * @property-read SupportTicket $ticket
 * @property-read User|null $author
 */
final class SupportMessage extends Model
{
    public const ?string UPDATED_AT = null;

    public const int MAX_LENGTH = 5000;

    protected $fillable = ['ticket_id', 'user_id', 'from_platform', 'body'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ticket_id' => 'integer', 'user_id' => 'integer', 'from_platform' => 'boolean'];
    }

    /**
     * @return BelongsTo<SupportTicket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<SupportAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(SupportAttachment::class, 'message_id');
    }
}
