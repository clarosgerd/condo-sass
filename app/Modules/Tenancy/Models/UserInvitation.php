<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use App\Shared\Tenancy\CondominiumScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Invitación de un usuario a un condominio con un rol y, opcionalmente, una vivienda (C7).
 * Se guarda el hash del token, nunca el token.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $email
 * @property CondominiumRole $role
 * @property int|null $unit_id
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $accepted_at
 * @property int|null $invited_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Condominium $condominium
 * @property-read Unit|null $unit
 * @property-read User|null $inviter
 */
class UserInvitation extends Model
{
    use Audited, BelongsToCondominium;

    /** Días que dura el enlace. */
    public const int EXPIRES_IN_DAYS = 7;

    protected $fillable = ['email', 'role', 'unit_id', 'token_hash', 'expires_at', 'accepted_at', 'invited_by'];

    protected $hidden = ['token_hash'];

    /**
     * El hash del enlace no va a la auditoría.
     *
     * @var list<string>
     */
    protected array $auditExcept = ['token_hash'];

    /** Token nuevo para el enlace. Solo se guarda su hash. */
    public static function newToken(): string
    {
        return Str::random(48);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Busca por el token del enlace, en cualquier condominio: quien abre el enlace todavía no tiene
     * condominio activo. Es la única consulta de invitaciones sin el scope, y solo por el hash.
     */
    public static function findByToken(string $token): ?self
    {
        return static::query()
            ->withoutGlobalScope(CondominiumScope::class)
            ->where('token_hash', self::hashToken($token))
            ->first();
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isExpired(): bool
    {
        return ! $this->isAccepted() && $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return ! $this->isAccepted() && ! $this->isExpired();
    }

    public function status(): string
    {
        return match (true) {
            $this->isAccepted() => 'accepted',
            $this->isExpired() => 'expired',
            default => 'pending',
        };
    }

    public function isFor(User $user): bool
    {
        return mb_strtolower($user->email) === mb_strtolower($this->email);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => CondominiumRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Condominium, $this>
     */
    public function condominium(): BelongsTo
    {
        return $this->belongsTo(Condominium::class);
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
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function auditType(): string
    {
        return __('Invitación');
    }

    public function auditLabel(): string
    {
        return $this->email;
    }
}
