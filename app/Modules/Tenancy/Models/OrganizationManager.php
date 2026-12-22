<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * X1: una persona responsable de una administradora ante la plataforma.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property-read Organization $organization
 * @property-read User $user
 */
final class OrganizationManager extends Model
{
    use Audited;

    protected $fillable = ['organization_id', 'user_id'];

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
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
        return __('Responsable de administradora');
    }

    public function auditLabel(): string
    {
        return $this->user->name;
    }

    /** Es de la plataforma: no pertenece a ningún condominio. */
    public function auditCondominiumId(): null
    {
        return null;
    }
}
