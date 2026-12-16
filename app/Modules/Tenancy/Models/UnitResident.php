<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Persona que vive o es dueña de una vivienda. Una vivienda puede tener varios.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $unit_id
 * @property int $user_id
 * @property string $relation
 * @property bool $is_primary
 * @property bool $is_billing_contact
 * @property Carbon|null $since
 * @property Carbon|null $until
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UnitResident extends Model
{
    use BelongsToCondominium;

    public const RELATION_OWNER = 'owner';

    public const RELATION_TENANT = 'tenant';

    public const RELATION_FAMILY = 'family';

    protected $fillable = ['unit_id', 'user_id', 'relation', 'is_primary', 'is_billing_contact', 'since', 'until'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'is_billing_contact' => 'boolean',
            'since' => 'date',
            'until' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
