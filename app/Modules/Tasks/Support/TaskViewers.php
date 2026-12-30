<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @internal TV1 (TAR-13): quién más ve una tarea privada (o las que crea una recurrente).
 *
 * - Personal: quienes hacen tareas (`tasks.work`). Ven la tarea entera, comentan y suben fotos.
 * - Viviendas: las activas donde viven residentes (sin la de la administración). Sus residentes la
 *   ven como una pública.
 *
 * Al guardar se acepta lo que ya tenía, aunque esa persona haya dejado el puesto o la vivienda se
 * haya desactivado; lo nuevo tiene que estar vigente.
 */
final class TaskViewers
{
    /** Más viviendas que esto: mejor hacerla pública. */
    public const int MAX_UNITS = 50;

    public function __construct(
        private readonly ListMembersWithPermission $members,
        private readonly ListBillableUnits $units,
    ) {}

    /**
     * @param  list<int>  $staff
     * @param  list<int>  $units
     */
    public function sync(Task|RecurringTask $owner, array $staff, array $units): void
    {
        [$staffTable, $unitsTable, $key] = self::tables($owner);
        $current = self::of($owner);
        $staff = array_values(array_unique($staff));
        $units = array_values(array_unique($units));

        $newStaff = array_diff($staff, $current['staff']);
        if ($newStaff !== [] && $this->members->handle(Permission::TasksWork)->whereIn('users.id', $newStaff)->count() !== count($newStaff)) {
            throw ValidationException::withMessages(['staff_ids' => __('Alguien de la lista ya no hace tareas: sacalo y guardá de nuevo.')]);
        }

        if (count($units) > self::MAX_UNITS) {
            throw ValidationException::withMessages(['unit_ids' => __('Son más de :max viviendas: hacé la tarea visible para los residentes.', ['max' => self::MAX_UNITS])]);
        }

        $active = array_column($this->units->handle(), 'id');
        if (array_diff($units, $current['units'], $active) !== []) {
            throw ValidationException::withMessages(['unit_ids' => __('Alguna vivienda ya no está disponible: elegí otra.')]);
        }

        $row = ['condominium_id' => $owner->condominium_id, $key => $owner->id];
        DB::table($staffTable)->where($key, $owner->id)->whereNotIn('user_id', $staff)->delete();
        DB::table($staffTable)->insertOrIgnore(array_map(fn (int $id): array => [...$row, 'user_id' => $id], $staff));
        DB::table($unitsTable)->where($key, $owner->id)->whereNotIn('unit_id', $units)->delete();
        DB::table($unitsTable)->insertOrIgnore(array_map(fn (int $id): array => [...$row, 'unit_id' => $id], $units));
    }

    /**
     * @return array{staff: list<int>, units: list<int>}
     */
    public static function of(Task|RecurringTask $owner): array
    {
        [$staffTable, $unitsTable, $key] = self::tables($owner);

        return [
            'staff' => array_values(DB::table($staffTable)->where($key, $owner->id)->orderBy('user_id')->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all()),
            'units' => array_values(DB::table($unitsTable)->where($key, $owner->id)->orderBy('unit_id')->pluck('unit_id')->map(fn (mixed $id): int => (int) $id)->all()),
        ];
    }

    /**
     * Para el formulario: lo elegido y las viviendas activas para elegir. Una que ya estaba elegida y
     * se desactivó no aparece, pero se conserva al guardar. El personal sale de la misma lista que el
     * responsable.
     *
     * @return array{staff_ids: list<int>, unit_ids: list<int>, units: list<array{value: string, label: string}>}
     */
    public function form(Task|RecurringTask|null $owner): array
    {
        $current = $owner === null ? ['staff' => [], 'units' => []] : self::of($owner);

        return [
            'staff_ids' => $current['staff'],
            'unit_ids' => $current['units'],
            'units' => array_map(fn (array $unit): array => ['value' => (string) $unit['id'], 'label' => $unit['code']], $this->units->handle()),
        ];
    }

    /**
     * Para mostrar en la tarea: los nombres y los códigos, en orden.
     *
     * @return array{staff: list<string>, units: list<string>}
     */
    public static function describe(Task|RecurringTask $owner): array
    {
        [$staffTable, $unitsTable, $key] = self::tables($owner);

        return [
            'staff' => array_values(DB::table($staffTable)->join('users', 'users.id', '=', "{$staffTable}.user_id")
                ->where($key, $owner->id)->orderBy('users.name')->pluck('users.name')->map(fn (mixed $name): string => (string) $name)->all()),
            'units' => array_values(DB::table($unitsTable)->join('units', 'units.id', '=', "{$unitsTable}.unit_id")
                ->where($key, $owner->id)->pluck('units.code')->map(fn (mixed $code): string => (string) $code)
                ->sort(SORT_NATURAL)->all()),
        ];
    }

    public static function isStaff(Task $task, int $userId): bool
    {
        return DB::table('task_staff')->where('task_id', $task->id)->where('user_id', $userId)->exists();
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private static function tables(Task|RecurringTask $owner): array
    {
        return $owner instanceof Task
            ? ['task_staff', 'task_units', 'task_id']
            : ['recurring_task_staff', 'recurring_task_units', 'recurring_task_id'];
    }
}
