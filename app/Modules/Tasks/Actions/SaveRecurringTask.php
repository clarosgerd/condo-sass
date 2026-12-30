<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Enums\RecurrenceFrequency;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\Recurrence;
use App\Modules\Tasks\Support\TaskViewers;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use App\Shared\Tenancy\Sequences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RC1 (TAR-12): crea o edita una tarea recurrente. Al crearla recibe su número R.
 *
 * La categoría, la ubicación y el responsable se controlan como en SaveTask: del condominio y
 * activos, salvo los que ya tenía. La regla se normaliza según la frecuencia: la diaria no tiene
 * «cada N» ni día del mes; la semanal, día del mes; la mensual, días de la semana. Cambiarla no toca
 * las tareas que ya salieron de ella.
 */
final class SaveRecurringTask
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly ListMembersWithPermission $members,
        private readonly DescribeActiveCondominium $condominium,
        private readonly TaskViewers $viewers,
    ) {}

    /**
     * @param  array{title: string, description: string|null, priority: TaskPriority, category_id: int, location_id: int|null, assignee_id: int|null, notes: string|null, is_public: bool, frequency: RecurrenceFrequency, interval: int, weekdays: list<int>, month_day: int|null, starts_on: CarbonImmutable, ends_on: CarbonImmutable|null, lead_days: int, staff_ids?: list<int>, unit_ids?: list<int>}  $data
     */
    public function handle(?RecurringTask $recurring, array $data, ?int $userId = null): RecurringTask
    {
        $this->check('category_id', $data['category_id'], $recurring?->category_id,
            fn (int $id): bool => TaskCategory::query()->whereKey($id)->where('is_active', true)->exists());
        $this->check('location_id', $data['location_id'], $recurring?->location_id,
            fn (int $id): bool => Location::query()->whereKey($id)->where('is_active', true)->exists());
        $this->check('assignee_id', $data['assignee_id'], $recurring?->assignee_id,
            fn (int $id): bool => $this->members->handle(Permission::TasksWork)->whereKey($id)->exists());

        // TV1 (TAR-13): quién más ve las tareas que crea.
        $viewers = array_key_exists('staff_ids', $data) || array_key_exists('unit_ids', $data)
            ? [$data['staff_ids'] ?? [], $data['unit_ids'] ?? []]
            : null;
        unset($data['staff_ids'], $data['unit_ids']);
        $values = [...$data, ...self::rule($data), 'starts_on' => $data['starts_on']->toDateString(), 'ends_on' => $data['ends_on']?->toDateString()];

        return DB::transaction(function () use ($recurring, $values, $userId, $viewers): RecurringTask {
            if ($recurring === null) {
                $recurring = new RecurringTask($values);
                $recurring->forceFill([
                    'number' => $this->sequences->next('recurring_tasks'),
                    'created_by' => $userId,
                    // RC2: lo que tocaba antes de hoy no se crea.
                    'active_since' => CarbonImmutable::now($this->condominium->handle()['timezone'])->toDateString(),
                ])->save();
            } else {
                $recurring->fill($values)->save();
            }

            if ($viewers !== null) {
                $this->viewers->sync($recurring, ...$viewers);
            }

            return $recurring;
        });
    }

    /**
     * @param  array{frequency: RecurrenceFrequency, interval: int, weekdays: list<int>, month_day: int|null}  $data
     * @return array{interval: int, weekdays: list<int>|null, month_day: int|null}
     */
    private static function rule(array $data): array
    {
        return match ($data['frequency']) {
            RecurrenceFrequency::Daily => [
                'interval' => 1,
                'weekdays' => $data['weekdays'] === [] ? null : Recurrence::WORKDAYS,
                'month_day' => null,
            ],
            RecurrenceFrequency::Weekly => $data['weekdays'] === []
                ? throw ValidationException::withMessages(['weekdays' => __('Elegí al menos un día de la semana.')])
                : ['interval' => $data['interval'], 'weekdays' => $data['weekdays'], 'month_day' => null],
            RecurrenceFrequency::Monthly => $data['month_day'] === null
                ? throw ValidationException::withMessages(['month_day' => __('Elegí el día del mes.')])
                : ['interval' => $data['interval'], 'weekdays' => null, 'month_day' => $data['month_day']],
        };
    }

    /**
     * @param  callable(int): bool  $available
     */
    private function check(string $field, ?int $id, ?int $current, callable $available): void
    {
        if ($id !== null && $id !== $current && ! $available($id)) {
            throw ValidationException::withMessages([$field => __('Esa opción ya no está disponible: elegí otra.')]);
        }
    }
}
