<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Shared\Audit\Audited;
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
 * @property ResidentRelation $relation
 * @property bool $is_primary
 * @property bool $is_billing_contact
 * @property Carbon|null $since
 * @property Carbon|null $until
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read User $user
 */
class UnitResident extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['unit_id', 'user_id', 'relation', 'is_primary', 'is_billing_contact', 'since', 'until'];

    /** @var array<string, mixed> */
    protected $attributes = ['relation' => 'owner', 'is_primary' => false, 'is_billing_contact' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'relation' => ResidentRelation::class,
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

    public function auditType(): string
    {
        return __('Residente');
    }

    public function auditLabel(): string
    {
        return $this->user->name.' · '.$this->unit->code;
    }
}
