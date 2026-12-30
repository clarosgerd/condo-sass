<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tasks\Actions\PauseRecurringTask;
use App\Modules\Tasks\Actions\SaveRecurringTask;
use App\Modules\Tasks\Enums\RecurrenceFrequency;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Http\Requests\RecurringTaskRequest;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\Recurrence;
use App\Modules\Tasks\Support\TaskViewers;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RC1 (TAR-12): las tareas recurrentes del condominio, en su pestaña de Tareas. La lista muestra la
 * regla y la próxima fecha, calculada desde la regla. La autorización va en cada ruta (`can:`).
 */
final class RecurringTaskController extends Controller
{
    public function __construct(
        private readonly ListMembersWithPermission $members,
        private readonly DescribeActiveCondominium $condominium,
        private readonly TaskViewers $viewers,
    ) {}

    public function index(): Response
    {
        $today = $this->today();

        return Inertia::render('condominium/tasks/recurring/index', [
            'recurring' => RecurringTask::query()->with(['category:id,name', 'location:id,name', 'assignee:id,name', 'lastRun.task:id,number'])
                ->orderByDesc('is_active')->orderBy('number')->get()
                ->map(fn (RecurringTask $recurring): array => [
                    'id' => $recurring->id,
                    'number' => $recurring->label(),
                    'title' => $recurring->title,
                    'category' => $recurring->category?->name,
                    'location' => $recurring->location?->name,
                    'assignee' => $recurring->assignee?->name,
                    'rule' => $recurring->recurrence()->describe(),
                    'lead_days' => $recurring->lead_days,
                    'next' => $recurring->nextOccurrence($today)?->toDateString(),
                    'ends_on' => $recurring->ends_on?->toDateString(),
                    'is_active' => $recurring->is_active,
                    // RC2: la última tarea que creó (puede haberse borrado).
                    'last' => $recurring->lastRun === null ? null : [
                        'occurs_on' => $recurring->lastRun->occurs_on->toDateString(),
                        'task_id' => $recurring->lastRun->task?->id,
                        'task_number' => $recurring->lastRun->task?->label(),
                    ],
                ])->values(),
            'pending' => RequestInboxController::pending(),
            'can' => [
                'view_all' => true,
                'create' => Gate::allows('create', Task::class),
                'manage' => Gate::allows('create', RecurringTask::class),
            ],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(RecurringTaskRequest $request, SaveRecurringTask $save): RedirectResponse
    {
        $recurring = $save->handle(null, $request->recurringData(), $request->user()?->id);

        return $this->toIndex(__('Tarea recurrente :number creada.', ['number' => $recurring->label()]));
    }

    public function edit(RecurringTask $recurringTask): Response
    {
        return $this->form($recurringTask);
    }

    public function update(RecurringTaskRequest $request, RecurringTask $recurringTask, SaveRecurringTask $save): RedirectResponse
    {
        $save->handle($recurringTask, $request->recurringData(), $request->user()?->id);

        return $this->toIndex(__('Tarea recurrente :number guardada.', ['number' => $recurringTask->label()]));
    }

    public function pause(RecurringTask $recurringTask, PauseRecurringTask $pause): RedirectResponse
    {
        $pause->handle($recurringTask);

        return $this->toIndex(__('Tarea recurrente :number pausada: no va a crear tareas.', ['number' => $recurringTask->label()]));
    }

    public function resume(RecurringTask $recurringTask, PauseRecurringTask $pause): RedirectResponse
    {
        $pause->handle($recurringTask, pause: false);
        $next = $recurringTask->nextOccurrence($this->today());

        return $this->toIndex($next === null
            ? __('Tarea recurrente :number reactivada, pero ya no tiene fechas: revisá hasta cuándo va.', ['number' => $recurringTask->label()])
            : __('Tarea recurrente :number reactivada. Próxima: :date.', ['number' => $recurringTask->label(), 'date' => $next->format('d/m/Y')]));
    }

    private function form(?RecurringTask $recurring): Response
    {
        return Inertia::render('condominium/tasks/recurring/form', [
            'recurring' => $recurring === null ? null : [
                'id' => $recurring->id,
                'number' => $recurring->label(),
                'title' => $recurring->title,
                'description' => $recurring->description,
                'priority' => $recurring->priority->value,
                'category_id' => $recurring->category_id,
                'location_id' => $recurring->location_id,
                'assignee_id' => $recurring->assignee_id,
                'notes' => $recurring->notes,
                'is_public' => $recurring->is_public,
                'frequency' => $recurring->frequency->value,
                'interval' => $recurring->interval,
                'weekdays' => $recurring->weekdays ?? [],
                'month_day' => $recurring->month_day,
                'starts_on' => $recurring->starts_on->toDateString(),
                'ends_on' => $recurring->ends_on?->toDateString(),
                'lead_days' => $recurring->lead_days,
            ],
            'today' => $this->today()->toDateString(),
            'frequencies' => array_map(fn (RecurrenceFrequency $frequency): array => ['value' => $frequency->value, 'label' => $frequency->label()], RecurrenceFrequency::cases()),
            'weekdays' => array_map(fn (int $day): array => ['value' => (string) $day, 'label' => Recurrence::dayName($day)], range(1, 7)),
            'max' => ['interval' => Recurrence::MAX_INTERVAL, 'lead_days' => RecurringTask::MAX_LEAD_DAYS],
            'priorities' => array_map(fn (TaskPriority $priority): array => ['value' => $priority->value, 'label' => $priority->label()], TaskPriority::cases()),
            // Los activos, y el que ya tiene aunque se haya desactivado.
            'categories' => TaskCategory::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $recurring?->category_id))
                ->orderBy('name')->get()->map(fn (TaskCategory $category): array => self::option($category->id, $category->name))->values(),
            'locations' => Location::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $recurring?->location_id))
                ->orderBy('name')->get()->map(fn (Location $location): array => self::option($location->id, $location->name))->values(),
            'assignees' => $this->assignees($recurring),
            // TV1: quién más ve las tareas que crea.
            'viewers' => $this->viewers->form($recurring),
        ]);
    }

    /**
     * Quienes pueden tener una tarea asignada, y quien ya la tiene aunque haya dejado el puesto.
     *
     * @return list<array{value: string, label: string}>
     */
    private function assignees(?RecurringTask $recurring): array
    {
        $people = $this->members->handle(Permission::TasksWork)->get(['users.id', 'users.name']);
        $current = $recurring?->assignee;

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

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();
    }

    private function toIndex(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('condominium.tasks.recurring.index');
    }
}
