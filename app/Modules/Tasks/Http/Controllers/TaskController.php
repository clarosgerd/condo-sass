<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Billing\Actions\ListTaskExpenses;
use App\Modules\Tasks\Actions\ArchiveTask;
use App\Modules\Tasks\Actions\ChangeTaskStatus;
use App\Modules\Tasks\Actions\ConvertRequest;
use App\Modules\Tasks\Actions\DeleteTask;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Http\Requests\TaskRequest;
use App\Modules\Tasks\Http\Requests\TaskStatusRequest;
use App\Modules\Tasks\Listings\TaskList;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\Entries;
use App\Modules\Tasks\Support\TaskBoard;
use App\Modules\Tasks\Support\TaskHistory;
use App\Modules\Tasks\Support\TaskShare;
use App\Modules\Tasks\Support\TaskViewers;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * R2 (TAR-02, TAR-03): las tareas del condominio. Mantenimiento ve solo las que tiene asignadas. La
 * autorización va en cada ruta (`can:`).
 */
final class TaskController extends Controller
{
    public function __construct(
        private readonly ListMembersWithPermission $members,
        private readonly TaskViewers $viewers,
    ) {}

    public function index(Request $request): Response
    {
        $viewAll = Gate::allows('viewAll', Task::class);
        $list = new TaskList($request, $viewAll ? null : (int) $request->user()?->id);

        return Inertia::render('condominium/tasks/index', [
            'tasks' => $list->listing->paginate($list->query())->through(fn (Task $task): array => self::present($task, $list->today)),
            'filters' => $list->filters(),
            'statuses' => TaskList::statusOptions(),
            'priorities' => self::priorities(),
            'categories' => self::categories(),
            'assignees' => $viewAll ? $this->assignees(null) : [],
            'pending' => $viewAll ? RequestInboxController::pending() : 0,
            'can' => ['view_all' => $viewAll, 'create' => Gate::allows('create', Task::class)],
        ]);
    }

    /** R3 (TAR-01): el tablero, una columna por estado. */
    public function board(Request $request): Response
    {
        $viewAll = Gate::allows('viewAll', Task::class);
        $list = new TaskList($request, $viewAll ? null : (int) $request->user()?->id);

        return Inertia::render('condominium/tasks/board', [
            'columns' => array_map(fn (array $column): array => [
                'status' => $column['status']->value,
                'label' => $column['status']->label(),
                'total' => $column['total'],
                'tasks' => $column['tasks']->map(fn (Task $task): array => [
                    ...self::present($task, $list->today),
                    'next' => self::next($task),
                ])->values(),
            ], TaskBoard::columns($list)),
            'done_days' => TaskBoard::DONE_DAYS,
            'filters' => $list->filters(),
            'priorities' => self::priorities(),
            'categories' => self::categories(),
            'assignees' => $viewAll ? $this->assignees(null) : [],
            'pending' => $viewAll ? RequestInboxController::pending() : 0,
            'can' => ['view_all' => $viewAll, 'create' => Gate::allows('create', Task::class)],
        ]);
    }

    /** Con ?solicitud=, convierte esa solicitud (T2). */
    public function create(Request $request): Response
    {
        $from = $request->integer('solicitud');

        return $this->form(null, $from === 0 ? null : ResidentRequest::query()->whereNull('task_id')->findOrFail($from));
    }

    public function store(TaskRequest $request, SaveTask $save, ConvertRequest $convert): RedirectResponse
    {
        $from = $request->integer('request_id');
        $task = $from === 0
            ? $save->handle(null, $request->taskData(), $request->user()?->id)
            : $convert->handle(ResidentRequest::query()->findOrFail($from), $request->taskData(), $request->user()?->id);

        return $this->toTask($task, __('Tarea :number creada.', ['number' => $task->label()]));
    }

    public function show(Task $task, DescribeActiveCondominium $condominium, ListTaskExpenses $expenses, TaskShare $share): Response
    {
        $task->load(['category', 'location', 'assignee:id,name', 'creator:id,name', 'attachments.user:id,name', 'comments.user:id,name', 'requests.user:id,name', 'requests.attachments', 'recurringRun.recurringTask']);
        $recurring = $task->recurringRun?->recurringTask;
        $manages = Gate::allows('update', $task);
        $statuses = match (true) {
            ! Gate::allows('changeStatus', $task) => [],
            $manages => TaskStatus::cases(),
            default => TaskStatus::forWorker(),
        };

        return Inertia::render('condominium/tasks/show', [
            'task' => [
                ...self::present($task, CarbonImmutable::now($condominium->handle()['timezone'])->toDateString()),
                'description' => $task->description,
                'notes' => $task->notes,
                'is_public' => $task->is_public,
                'category_kind' => $task->category?->kind->label(),
                'creator' => $task->creator?->name,
                'completed_at' => $task->completed_at?->toIso8601String(),
                'archived_at' => $task->archived_at?->toIso8601String(),
                // TV1: con quién más se compartió, para quien ve todas las tareas.
                'shared_with' => ! $task->is_public && Gate::allows('viewAll', Task::class) ? TaskViewers::describe($task) : null,
                // RC2: la recurrente de la que salió; el enlace, para quien la puede editar.
                'recurring' => $recurring === null ? null : [
                    'label' => $recurring->label().' · '.$recurring->title,
                    'id' => Gate::allows('update', $recurring) ? $recurring->id : null,
                ],
            ],
            'statuses' => array_map(fn (TaskStatus $status): array => ['value' => $status->value, 'label' => $status->label()], $statuses),
            'attachments' => Entries::attachments($task),
            // RE5 (EGR-06): lo gastado en la tarea, para quien ve los egresos.
            'expenses' => $expenses->handle($task->id),
            'comments' => Entries::comments($task),
            'requests' => $task->requests->map(fn (ResidentRequest $own): array => [
                'id' => $own->id,
                'title' => $own->title,
                'description' => $own->description,
                'user' => Gate::allows('resolve', $own) ? $own->user?->name : null,
                'created_at' => $own->created_at?->toIso8601String(),
                'attachments' => Entries::attachments($own->setRelation('task', $task)),
            ])->values(),
            'history' => TaskHistory::of($task),
            'limits' => Entries::limits(),
            // TW2 (TAR-14): compartirla por WhatsApp, solo si es pública y para quien la administra.
            'share' => $task->is_public && $task->archived_at === null && $manages ? $share->of($task) : null,
            'can' => [
                'update' => $manages,
                'manage_archived' => Gate::allows('manageArchived', $task),
                'attach' => Gate::allows('attach', $task),
                'comment' => Gate::allows('comment', $task),
                'view_requests' => Gate::allows('viewAny', ResidentRequest::class),
            ],
        ]);
    }

    public function edit(Task $task): Response
    {
        return $this->form($task);
    }

    public function update(TaskRequest $request, Task $task, SaveTask $save): RedirectResponse
    {
        $save->handle($task, $request->taskData(), $request->user()?->id);

        return $this->toTask($task, __('Tarea guardada.'));
    }

    public function status(TaskStatusRequest $request, Task $task, ChangeTaskStatus $change): RedirectResponse
    {
        $change->handle($task, $request->status(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tarea :number: :status.', ['number' => $task->label(), 'status' => $task->status->label()])]);

        // Se cambia desde el tablero o desde la tarea: se queda donde estaba.
        return back(fallback: route('condominium.tasks.show', $task));
    }

    /** S3 (TAR-08). */
    public function archive(Task $task, ArchiveTask $archive): RedirectResponse
    {
        $archive->handle($task);

        return $this->toTask($task, __('Tarea archivada.'));
    }

    public function restore(Task $task, ArchiveTask $archive): RedirectResponse
    {
        $archive->handle($task, archive: false);

        return $this->toTask($task, __('Tarea restaurada.'));
    }

    public function destroy(Task $task, DeleteTask $delete): RedirectResponse
    {
        $delete->handle($task);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tarea :number borrada.', ['number' => $task->label()])]);

        return to_route('condominium.tasks.index', ['status' => TaskList::ARCHIVED]);
    }

    /**
     * El paso que sigue, para el botón de la tarjeta: solo si quien mira puede darlo.
     *
     * @return array{value: string, label: string}|null
     */
    private static function next(Task $task): ?array
    {
        $next = match ($task->status) {
            TaskStatus::New => [TaskStatus::InProgress, __('Empezar')],
            TaskStatus::InProgress => [TaskStatus::InReview, __('Pasar a revisión')],
            TaskStatus::InReview => [TaskStatus::Done, __('Finalizar')],
            TaskStatus::Done => null,
        };

        if ($next === null || ! Gate::allows('changeStatus', $task)
            || (! in_array($next[0], TaskStatus::forWorker(), true) && ! Gate::allows('update', $task))) {
            return null;
        }

        return ['value' => $next[0]->value, 'label' => (string) $next[1]];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function categories(): array
    {
        return array_values(TaskCategory::query()->orderBy('name')->get()
            ->map(fn (TaskCategory $category): array => self::option($category->id, $category->name))->all());
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(Task $task, string $today): array
    {
        return [
            'id' => $task->id,
            'number' => $task->label(),
            'title' => $task->title,
            'status' => $task->status->value,
            'status_label' => $task->status->label(),
            'priority' => $task->priority->value,
            'priority_label' => $task->priority->label(),
            'category' => $task->category?->name,
            'location' => $task->location?->name,
            'assignee' => $task->assignee?->name,
            'due_date' => $task->due_date?->toDateString(),
            'overdue' => $task->isOverdue($today),
            'due_soon' => $task->isDueSoon($today),
            'created_at' => $task->created_at?->toIso8601String(),
        ];
    }

    private function form(?Task $task, ?ResidentRequest $from = null): Response
    {
        return Inertia::render('condominium/tasks/form', [
            'task' => $task === null ? null : [
                'id' => $task->id,
                'number' => $task->label(),
                'title' => $task->title,
                'description' => $task->description,
                'priority' => $task->priority->value,
                'category_id' => $task->category_id,
                'location_id' => $task->location_id,
                'assignee_id' => $task->assignee_id,
                'due_date' => $task->due_date?->toDateString(),
                'notes' => $task->notes,
                'is_public' => $task->is_public,
            ],
            // T2: al convertir una solicitud, el formulario arranca con lo que escribió quien la envió.
            'request' => $from === null ? null : $from->only(['id', 'title', 'description', 'category_id', 'location_id']),
            'priorities' => self::priorities(),
            // Los activos, y el que ya tiene aunque se haya desactivado.
            'categories' => TaskCategory::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $task->category_id ?? $from?->category_id))
                ->orderBy('name')->get()->map(fn (TaskCategory $category): array => self::option($category->id, $category->name))->values(),
            'locations' => Location::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $task->location_id ?? $from?->location_id))
                ->orderBy('name')->get()->map(fn (Location $location): array => self::option($location->id, $location->name))->values(),
            'assignees' => $this->assignees($task),
            // TV1: quién más la ve si es privada.
            'viewers' => $this->viewers->form($task),
        ]);
    }

    /**
     * Quienes pueden tener una tarea asignada, y quien ya la tiene aunque haya dejado el puesto.
     *
     * @return list<array{value: string, label: string}>
     */
    private function assignees(?Task $task): array
    {
        $people = $this->members->handle(Permission::TasksWork)->get(['users.id', 'users.name']);
        $current = $task?->assignee;

        if ($current !== null && ! $people->contains('id', $current->id)) {
            $people->push($current);
        }

        return array_values($people->map(fn (User $user): array => self::option($user->id, $user->name))->all());
    }

    /**
     * @return array{value: string, label: string}
     */
    private static function option(int $id, string $name): array
    {
        return ['value' => (string) $id, 'label' => $name];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function priorities(): array
    {
        return array_map(fn (TaskPriority $priority): array => ['value' => $priority->value, 'label' => $priority->label()], TaskPriority::cases());
    }

    private function toTask(Task $task, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('condominium.tasks.show', $task);
    }
}
