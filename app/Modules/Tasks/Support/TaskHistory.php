<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Models\User;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Shared\Audit\Activity;
use Carbon\CarbonImmutable;

/**
 * @internal S2 (TAR-05): el historial de una tarea, leído de la auditoría y dicho en palabras. Lo más
 * nuevo primero, hasta LIMIT cambios.
 */
final class TaskHistory
{
    public const int LIMIT = 50;

    /**
     * @return list<array{id: int, who: string|null, at: string|null, changes: list<string>}>
     */
    public static function of(Task $task): array
    {
        $activities = Activity::query()->inActiveCondominium()
            ->where('subject_type', $task->getMorphClass())->where('subject_id', $task->id)
            ->with('causer')->orderByDesc('id')->limit(self::LIMIT)->get();

        $values = $activities->map(fn (Activity $activity): array => (array) ($activity->attribute_changes?->get('attributes') ?? []));
        $names = [
            'assignee_id' => User::query()->whereKey($values->pluck('assignee_id')->filter()->unique()->all())->pluck('name', 'id')->all(),
            'category_id' => TaskCategory::query()->pluck('name', 'id')->all(),
            'location_id' => Location::query()->pluck('name', 'id')->all(),
        ];

        $history = [];

        foreach ($activities as $index => $activity) {
            $history[] = [
                'id' => (int) $activity->id,
                'who' => $activity->causer instanceof User ? $activity->causer->name : null,
                'at' => $activity->created_at?->toIso8601String(),
                'changes' => $activity->event === 'created'
                    ? [(string) __('Creó la tarea.')]
                    : self::describe($values[$index] ?? [], $names),
            ];
        }

        return array_values(array_filter($history, fn (array $entry): bool => $entry['changes'] !== []));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<string, array<array-key, mixed>>  $names
     * @return list<string>
     */
    private static function describe(array $values, array $names): array
    {
        $changes = [];

        foreach ($values as $field => $value) {
            $text = is_scalar($value) ? (string) $value : null;
            $name = $text === null ? null : ($names[$field][$text] ?? null);

            $changes[] = match ($field) {
                'status' => __('Pasó la tarea a «:value».', ['value' => TaskStatus::tryFrom((string) $text)?->label() ?? $text]),
                'priority' => __('Prioridad: :value.', ['value' => TaskPriority::tryFrom((string) $text)?->label() ?? $text]),
                'assignee_id' => $text === null ? __('Quitó al responsable.') : __('Responsable: :value.', ['value' => $name ?? '—']),
                'category_id' => __('Categoría: :value.', ['value' => $name ?? '—']),
                'location_id' => $text === null ? __('Quitó la ubicación.') : __('Ubicación: :value.', ['value' => $name ?? '—']),
                'due_date' => $text === null ? __('Quitó la fecha límite.') : __('Fecha límite: :value.', ['value' => CarbonImmutable::parse(substr($text, 0, 10))->format('d/m/Y')]),
                'is_public' => $value ? __('La hizo visible para los residentes.') : __('La hizo privada.'),
                'title' => __('Cambió el título.'),
                'description' => __('Cambió la descripción.'),
                'notes' => __('Cambió las observaciones.'),
                'archived_at' => $text === null ? __('Restauró la tarea.') : __('Archivó la tarea.'),
                default => null,
            };
        }

        return array_values(array_filter($changes, is_string(...)));
    }
}
