<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Models\User;
use App\Modules\Access\Enums\InvitationStatus;
use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Support\InvitationToken;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use App\Shared\Tenancy\CondominiumScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * N1 (ACC-09): la invitación de un residente a una visita o a un grupo. No se borra: se anula.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $public_id
 * @property string $code
 * @property int $unit_id
 * @property int $host_id
 * @property bool $by_administration
 * @property VisitType $type
 * @property string $name el invitado o el grupo
 * @property string|null $document CI
 * @property string|null $plate
 * @property Carbon $valid_from
 * @property Carbon $valid_until
 * @property int $max_uses
 * @property int $uses
 * @property string|null $instructions
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $host
 */
final class VisitInvitation extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = [
        'public_id', 'code', 'unit_id', 'host_id', 'by_administration', 'type', 'name', 'document', 'plate',
        'valid_from', 'valid_until', 'max_uses', 'uses', 'instructions', 'revoked_at',
    ];

    protected $hidden = ['public_id', 'code'];

    /** @var array<string, mixed> */
    protected $attributes = ['type' => 'person', 'by_administration' => false, 'max_uses' => 1, 'uses' => 0];

    /**
     * Lo que abre la puerta no va a la auditoría; los usos ya quedan como visitas.
     *
     * @var list<string>
     */
    protected array $auditExcept = ['public_id', 'code', 'uses'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => VisitType::class,
            'by_administration' => 'boolean',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'max_uses' => 'integer',
            'uses' => 'integer',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Busca por el token del enlace en cualquier condominio: quien lo abre no tiene cuenta ni
     * condominio activo. Es la única consulta sin el scope, y solo con la firma ya verificada.
     */
    public static function findByToken(string $token): ?self
    {
        $publicId = InvitationToken::read($token);

        return $publicId === null ? null : self::query()
            ->withoutGlobalScope(CondominiumScope::class)
            ->where('public_id', $publicId)
            ->first();
    }

    public function token(): string
    {
        return InvitationToken::make($this->public_id);
    }

    /** El código como se lee y se dicta: ABCD-2345. */
    public function formattedCode(): string
    {
        return substr($this->code, 0, 4).'-'.substr($this->code, 4);
    }

    public function status(): InvitationStatus
    {
        return match (true) {
            $this->revoked_at !== null => InvitationStatus::Revoked,
            $this->uses >= $this->max_uses => InvitationStatus::Used,
            $this->valid_until->isPast() => InvitationStatus::Expired,
            $this->valid_from->isFuture() => InvitationStatus::Scheduled,
            default => InvitationStatus::Active,
        };
    }

    /**
     * Las que todavía sirven, hoy o más adelante (InvitationStatus::isOpen).
     *
     * @param  Builder<VisitInvitation>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('revoked_at')->whereColumn('uses', '<', 'max_uses')->where('valid_until', '>=', now());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    /** Quién invita, para el guardia y el invitado: el residente o "Administración" (O3). */
    public function hostLabel(): string
    {
        return $this->by_administration ? (string) __('Administración') : $this->host->name;
    }

    /**
     * Las que hizo ese residente. Las que cargó para la administración no son suyas (O3).
     *
     * @param  Builder<VisitInvitation>  $query
     */
    public function scopeHostedBy(Builder $query, int $userId): void
    {
        $query->where('host_id', $userId)->where('by_administration', false);
    }

    public function auditType(): string
    {
        return __('Invitación de visita');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
