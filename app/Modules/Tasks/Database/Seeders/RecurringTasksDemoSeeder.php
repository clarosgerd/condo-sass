<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Database\Seeders;

use App\Modules\Tasks\Actions\GenerateRecurringTasks;
use App\Modules\Tasks\Actions\SaveRecurringTask;
use App\Modules\Tasks\Enums\RecurrenceFrequency;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\Recurrence;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * RC2 (TAR-12): tareas recurrentes de ejemplo en cada condominio (diaria, semanal cada 2 semanas,
 * semestral y trimestral) y las tareas que ya tocan. Corre al final, para no cambiar los egresos
 * aplicados a tareas de la demo. Idempotente: si ya hay recurrentes, no hace nada; las tareas que
 * vengan después las crea el comando diario.
 */
final class RecurringTasksDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, ListMembersWithPermission $members, SaveRecurringTask $save, GenerateRecurringTasks $generate): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($members, $save, $generate): void {
            if (RecurringTask::query()->exists()) {
                return;
            }

            $worker = $members->handle(Permission::TasksWork)->where('users.email', 'mantenimiento@demo.test')->value('users.id');
            $start = CarbonImmutable::today()->startOfMonth();

            foreach ([
                ['Barrer el ingreso', 'Otros', 'Ingreso', RecurrenceFrequency::Daily, 1, Recurrence::WORKDAYS, null, 0, $worker, false],
                ['Revisar las bombas de agua', 'Agua y cañerías', null, RecurrenceFrequency::Weekly, 2, [1], null, 1, $worker, false],
                ['Limpieza de tanques de agua', 'Agua y cañerías', null, RecurrenceFrequency::Monthly, 6, [], 10, 5, $worker, true],
                ['Fumigación de áreas comunes', 'Otros', null, RecurrenceFrequency::Monthly, 3, [], 15, 7, null, true],
            ] as [$title, $category, $location, $frequency, $interval, $weekdays, $monthDay, $lead, $assignee, $public]) {
                $save->handle(null, [
                    'title' => $title,
                    'description' => null,
                    'priority' => TaskPriority::Medium,
                    'category_id' => (int) (TaskCategory::query()->where('name', $category)->value('id') ?? TaskCategory::query()->value('id')),
                    'location_id' => $location === null ? null : Location::query()->where('name', $location)->value('id'),
                    'assignee_id' => $assignee,
                    'notes' => $public ? 'Avisar a los residentes un día antes por el corte de agua.' : null,
                    'is_public' => $public,
                    'frequency' => $frequency,
                    'interval' => $interval,
                    'weekdays' => $weekdays,
                    'month_day' => $monthDay,
                    'starts_on' => $start,
                    'ends_on' => null,
                    'lead_days' => $lead,
                ]);
            }

            $generate->handle();
        });
    }
}
