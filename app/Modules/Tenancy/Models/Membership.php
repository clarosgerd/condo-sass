<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Relación usuario ↔ condominio. El rol dentro del condominio llega con spatie/permission (B5).
 *
 * NO usa BelongsToCondominium a propósito: se consulta ANTES de fijar el condominio activo (es lo
 * que dice a qué condominios puede entrar el usuario). Está en la lista de excepciones del test de
 * arquitectura.
 *
 * @property int $id
 * @property int $user_id
 * @property int $condominium_id
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Condominium $condominium
 * @property-read User $user
 */
class Membership extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = ['user_id', 'condominium_id', 'status'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::STATUS_ACTIVE];

    /**
     * Membresías activas en condominios cuya administradora está activa, en orden de alta.
     *
     * @param  Builder<Membership>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->where('memberships.status', self::STATUS_ACTIVE)
            ->whereHas('condominium.organization', fn (Builder $q) => $q->where('status', OrganizationStatus::Active->value))
            ->orderBy('memberships.id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Condominium, $this>
     */
    public function condominium(): BelongsTo
    {
        return $this->belongsTo(Condominium::class);
    }
}
