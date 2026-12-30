<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Models\Alarm;
use App\Modules\Tenancy\Actions\DescribeUnits;
use Illuminate\Support\Collection;

/**
 * AL1 (ACC-18): cómo se muestra una alarma, en la web y en la API. Quien la activó solo se nombra
 * para portería y la administración.
 */
final class AlarmView
{
    public function __construct(private readonly DescribeUnits $units) {}

    /**
     * @param  iterable<Alarm>  $alarms
     * @return list<array{id: int, type: string, type_label: string, status: string, status_label: string, is_open: bool, note: string|null, unit: string|null, user: string|null, created_at: string|null, attended_at: string|null, attendant: string|null, closed_at: string|null, closer: string|null, resolution: string|null, cancelled_at: string|null}>
     */
    public function many(iterable $alarms, bool $withUser): array
    {
        $alarms = Collection::make($alarms);
        $units = $this->units->handle(array_values(array_filter($alarms->pluck('unit_id')->all(), is_int(...))));

        return array_values($alarms->map(fn (Alarm $alarm): array => [
            'id' => $alarm->id,
            'type' => $alarm->type->value,
            'type_label' => $alarm->type->label(),
            'status' => $alarm->status->value,
            'status_label' => $alarm->status->label(),
            'is_open' => $alarm->status->isOpen(),
            'note' => $alarm->note,
            'unit' => $alarm->unit_id === null ? null : ($units[$alarm->unit_id]['code'] ?? null),
            'user' => $withUser ? $alarm->user?->name : null,
            'created_at' => $alarm->created_at?->toIso8601String(),
            'attended_at' => $alarm->attended_at?->toIso8601String(),
            'attendant' => $alarm->attendant?->name,
            'closed_at' => $alarm->closed_at?->toIso8601String(),
            'closer' => $alarm->closer?->name,
            'resolution' => $alarm->resolution,
            'cancelled_at' => $alarm->cancelled_at?->toIso8601String(),
        ])->all());
    }

    /**
     * @return array{id: int, type: string, type_label: string, status: string, status_label: string, is_open: bool, note: string|null, unit: string|null, user: string|null, created_at: string|null, attended_at: string|null, attendant: string|null, closed_at: string|null, closer: string|null, resolution: string|null, cancelled_at: string|null}
     */
    public function one(Alarm $alarm, bool $withUser): array
    {
        return $this->many([$alarm], $withUser)[0];
    }

    /** Las relaciones que usa la vista. */
    public const array WITH = ['user:id,name', 'attendant:id,name', 'closer:id,name'];
}
