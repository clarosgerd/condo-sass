<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Models\User;
use App\Modules\Access\Enums\AuthorizedVisitorType;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * P1 (ACC-11): alguien que viene seguido a una unidad, con sus días y su horario en la hora del
 * condominio. No se borra: se pausa.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $unit_id no cambia: para otra unidad se carga de nuevo
 * @property int $host_id quien la cargó
 * @property bool $by_administration
 * @property AuthorizedVisitorType $type
 * @property string $name
 * @property string $document CI, en mayúsculas y sin espacios
 * @property string|null $plate
 * @property list<int> $days días ISO, 1 (lunes) a 7 (domingo)
 * @property string|null $starts_at
 * @property string|null $ends_at menor que starts_at: termina al día siguiente
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $host
 */
final class AuthorizedVisitor extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = [
        'unit_id', 'host_id', 'by_administration', 'type', 'name', 'document', 'plate', 'days', 'starts_at', 'ends_at', 'is_active',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['by_administration' => false, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'by_administration' => 'boolean',
            'type' => AuthorizedVisitorType::class,
            'days' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Las que cargó ese residente para su unidad, sin las que cargó para la administración.
     *
     * @param  Builder<AuthorizedVisitor>  $query
     */
    public function scopeHostedBy(Builder $query, int $userId): void
    {
        $query->where('host_id', $userId)->where('by_administration', false);
    }

    /** HH:MM, o null si vale todo el día. */
    public function startTime(): ?string
    {
        return $this->starts_at === null ? null : substr($this->starts_at, 0, 5);
    }

    public function endTime(): ?string
    {
        return $this->ends_at === null ? null : substr($this->ends_at, 0, 5);
    }

    /**
     * Si la esperan en ese momento (en la hora del condominio). Un turno que cruza la medianoche
     * pertenece al día en que empieza.
     */
    public function isExpectedAt(CarbonImmutable $local): bool
    {
        $today = in_array($local->dayOfWeekIso, $this->days, true);
        $start = $this->startTime();
        $end = $this->endTime();

        if ($start === null || $end === null) {
            return $today;
        }

        $time = $local->format('H:i');

        if ($start < $end) {
            return $today && $time >= $start && $time <= $end;
        }

        return ($today && $time >= $start)
            || (in_array($local->subDay()->dayOfWeekIso, $this->days, true) && $time <= $end);
    }

    /** "Lun, Mié, Vie · 08:00 a 18:00". */
    public function scheduleLabel(): string
    {
        $names = [1 => __('Lun'), 2 => __('Mar'), 3 => __('Mié'), 4 => __('Jue'), 5 => __('Vie'), 6 => __('Sáb'), 7 => __('Dom')];
        $days = match ($this->days) {
            [1, 2, 3, 4, 5, 6, 7] => __('Todos los días'),
            [1, 2, 3, 4, 5] => __('Lunes a viernes'),
            default => implode(', ', array_map(fn (int $day) => $names[$day], $this->days)),
        };
        $start = $this->startTime();
        $end = $this->endTime();

        return $days.' · '.match (true) {
            $start === null || $end === null => __('todo el día'),
            $end < $start => __(':start a :end del día siguiente', ['start' => $start, 'end' => $end]),
            default => __(':start a :end', ['start' => $start, 'end' => $end]),
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function hostLabel(): string
    {
        return $this->by_administration ? (string) __('Administración') : $this->host->name;
    }

    public function auditType(): string
    {
        return __('Visita frecuente');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
