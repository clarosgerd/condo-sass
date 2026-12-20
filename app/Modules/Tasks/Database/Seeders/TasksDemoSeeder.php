<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Database\Seeders;

use App\Modules\Tasks\Actions\AddComment;
use App\Modules\Tasks\Actions\ChangeTaskStatus;
use App\Modules\Tasks\Actions\LinkRequest;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Actions\SendRequest;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * R2: tareas de ejemplo en cada condominio, una por estado y una vencida. Corre después de
 * TenancyDemoSeeder. Idempotente: si ya hay tareas o solicitudes, no las
 * repite.
 */
final class TasksDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, ListMembersWithPermission $members, SaveTask $save, ChangeTaskStatus $change, AddComment $comment, SendRequest $send, LinkRequest $link): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($members, $save, $change, $comment, $send, $link): void {
            $this->tasks($members, $save, $change, $comment);
            $this->requests($members, $send, $link);
        });
    }

    private function tasks(ListMembersWithPermission $members, SaveTask $save, ChangeTaskStatus $change, AddComment $comment): void
    {
        if (Task::query()->exists()) {
            return;
        }

        $worker = $members->handle(Permission::TasksWork)->where('users.email', 'mantenimiento@demo.test')->value('users.id');
        $today = CarbonImmutable::today();

        foreach ([
            ['El ascensor no funciona', 'Se detiene en el piso 3. Ya se llamó al servicio técnico.', 'Ascensores', 'Ascensor', TaskPriority::High, $today->addDays(2), TaskStatus::InProgress],
            ['Cambiar focos del pasillo', 'Dos focos quemados en el segundo piso.', 'Iluminación', 'Pasillos', TaskPriority::Medium, $today->subDays(3), TaskStatus::New],
            ['Engrasar el portón del parqueo', null, 'Portones y parqueo', 'Parqueo', TaskPriority::Low, null, TaskStatus::InReview],
            ['Limpieza de tanques de agua', null, 'Agua y cañerías', null, TaskPriority::High, $today->subDays(5), TaskStatus::Done],
        ] as [$title, $description, $category, $location, $priority, $due, $status]) {
            $categoryId = TaskCategory::query()->where('name', $category)->value('id') ?? TaskCategory::query()->value('id');

            if ($categoryId === null) {
                return;
            }

            $task = $change->handle($save->handle(null, [
                'title' => $title, 'description' => $description, 'priority' => $priority,
                'category_id' => $categoryId,
                'location_id' => $location === null ? null : Location::query()->where('name', $location)->value('id'),
                'assignee_id' => $worker, 'due_date' => $due, 'notes' => null,
            ]), $status);

            if ($title === 'El ascensor no funciona') {
                $comment->handle($task, 'El técnico viene mañana a la mañana.', $worker === null ? null : (int) $worker);
            }
        }
    }

    /** Dos del propietario de ejemplo: una unida a la tarea del ascensor y otra sin responder. */
    private function requests(ListMembersWithPermission $members, SendRequest $send, LinkRequest $link): void
    {
        $resident = $members->handle(Permission::TasksRequest)->where('users.email', 'propietario@demo.test')->value('users.id');

        if ($resident === null || ResidentRequest::query()->exists()) {
            return;
        }

        foreach ([
            ['El ascensor se queda en el piso 3', 'Me pasó dos veces esta mañana.', 'Ascensores'],
            ['Perros sueltos en el jardín', 'Son dos, a la tarde y sin correa.', 'Mascotas'],
        ] as [$title, $description, $category]) {
            $categoryId = TaskCategory::query()->where('name', $category)->where('is_active', true)->value('id');

            if ($categoryId === null) {
                continue;
            }

            $request = $send->handle(['title' => $title, 'description' => $description, 'category_id' => $categoryId, 'location_id' => null], (int) $resident);
            $task = Task::query()->where('title', 'El ascensor no funciona')->whereNull('archived_at')->first();

            if ($category === 'Ascensores' && $task !== null) {
                $task->fill(['is_public' => true])->save();
                $link->handle($request, $task, null);
            }
        }
    }
}
