<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\RoundSchedule;
use Illuminate\Validation\ValidationException;

/**
 * RD1 (ACC-17): crea o edita una ronda con horario. Sus puntos tienen que ser del condominio y
 * estar activos.
 */
final class SaveRoundSchedule
{
    /**
     * @param  array{name: string, starts_at: string, ends_at: string, every_minutes: int, days: list<int>, checkpoint_ids: list<int>, is_active?: bool}  $data
     */
    public function handle(?RoundSchedule $schedule, array $data): RoundSchedule
    {
        $ids = array_values(array_unique(array_map('intval', $data['checkpoint_ids'])));
        $active = RoundCheckpoint::query()->whereKey($ids)->where('is_active', true)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if (count($active) !== count($ids)) {
            throw ValidationException::withMessages(['checkpoint_ids' => __('Elegí puntos activos del condominio.')]);
        }

        $days = array_values(array_unique(array_map('intval', $data['days'])));
        sort($days);

        $schedule ??= new RoundSchedule;
        $schedule->fill([
            'name' => trim($data['name']),
            'starts_at' => substr($data['starts_at'], 0, 5).':00',
            'ends_at' => substr($data['ends_at'], 0, 5).':00',
            'every_minutes' => $data['every_minutes'],
            'days' => $days,
            'checkpoint_ids' => $ids,
            'is_active' => $data['is_active'] ?? true,
        ])->save();

        return $schedule;
    }
}
