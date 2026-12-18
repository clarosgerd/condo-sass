<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Models\User;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * I2: quién leyó un comunicado y cuándo (la primera vez que lo abrió).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $announcement_id
 * @property int $user_id
 * @property Carbon $read_at
 * @property-read User $user
 */
class AnnouncementRead extends Model
{
    use BelongsToCondominium;

    public $timestamps = false;

    protected $fillable = ['announcement_id', 'user_id', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
