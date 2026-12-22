<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * RS1 (RES-01, RES-06): un área común que se reserva (salón, piscina, cancha), con sus reglas. No se
 * borra: se desactiva.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $name
 * @property string|null $description
 * @property string|null $photo_path
 * @property bool $is_active
 * @property list<int> $days
 * @property string|null $opens_at
 * @property string|null $closes_at
 * @property int $min_minutes
 * @property int $max_minutes
 * @property int $min_notice_hours
 * @property int $max_advance_days
 * @property int|null $monthly_limit
 * @property bool $requires_approval
 * @property int $price
 * @property int $booking_amount
 * @property int $deposit
 * @property int $balance_due_days
 * @property int $refund_notice_days
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Amenity extends Model
{
    use Audited, BelongsToCondominium;

    public const array ALL_DAYS = [1, 2, 3, 4, 5, 6, 7];

    protected $fillable = [
        'name', 'description', 'photo_path', 'is_active', 'days', 'opens_at', 'closes_at', 'min_minutes',
        'max_minutes', 'min_notice_hours', 'max_advance_days', 'monthly_limit', 'requires_approval', 'price',
        'booking_amount', 'deposit', 'balance_due_days', 'refund_notice_days',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true, 'requires_approval' => true, 'days' => '[1,2,3,4,5,6,7]', 'price' => 0,
        'booking_amount' => 0, 'deposit' => 0, 'balance_due_days' => 0, 'refund_notice_days' => 0,
    ];

    /**
     * La ruta de la foto no va a la auditoría: no dice nada y cambia con cada subida.
     *
     * @var list<string>
     */
    protected array $auditExcept = ['photo_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'requires_approval' => 'boolean',
            'days' => 'array',
            'price' => 'integer',
            'booking_amount' => 'integer',
            'deposit' => 'integer',
            'balance_due_days' => 'integer',
            'refund_notice_days' => 'integer',
        ];
    }

    /** @return HasMany<AmenityBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(AmenityBlock::class);
    }

    /** RP1: se cobra el uso o se pide garantía; la reserva espera el pago antes de confirmarse. */
    public function charges(): bool
    {
        return $this->price > 0 || $this->deposit > 0;
    }

    public function opensAt(): ?string
    {
        return $this->opens_at === null ? null : substr($this->opens_at, 0, 5);
    }

    public function closesAt(): ?string
    {
        return $this->closes_at === null ? null : substr($this->closes_at, 0, 5);
    }

    /** "Lun a vie · 08:00 a 22:00", para mostrar las reglas de un vistazo. */
    public function scheduleLabel(): string
    {
        $names = [1 => __('Lun'), 2 => __('Mar'), 3 => __('Mié'), 4 => __('Jue'), 5 => __('Vie'), 6 => __('Sáb'), 7 => __('Dom')];
        $days = $this->days;
        sort($days);
        $label = match ($days) {
            self::ALL_DAYS => __('Todos los días'),
            [1, 2, 3, 4, 5] => __('Lunes a viernes'),
            [6, 7] => __('Fines de semana'),
            default => implode(', ', array_map(fn (int $day) => $names[$day], $days)),
        };

        return $label.' · '.($this->opensAt() === null ? __('todo el día') : __(':start a :end', ['start' => $this->opensAt(), 'end' => $this->closesAt()]));
    }

    public function auditType(): string
    {
        return __('Área común');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
