<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Listings;

use App\Models\User;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * R2: las tareas, con filtros. Por defecto, las abiertas, primero las que vencen antes. Busca por
 * número, título o descripción. La usan la pantalla y la exportación.
 */
final class TaskList implements Exportable
{
    public const string OPEN = 'open';

    public const string OVERDUE = 'overdue';

    public const string ALL = 'all';

    public const string ARCHIVED = 'archived';

    /** Sin responsable, en el filtro de responsable. */
    public const string UNASSIGNED = 'none';

    public readonly Listing $listing;

    /** open, overdue, all, archived o un TaskStatus. */
    public readonly string $status;

    public readonly ?int $categoryId;

    public readonly ?TaskPriority $priority;

    public readonly string $assignee;

    public readonly string $today;

    /**
     * @param  int|null  $onlyAssignedTo  solo las de esta persona (mantenimiento)
     */
    public function __construct(Request $request, private readonly ?int $onlyAssignedTo = null)
    {
        $this->listing = Listing::fromRequest($request, [
            'number' => 'number',
            'due_date' => 'due_date',
            'created_at' => 'created_at',
        ], defaultSort: 'due_date');

        $status = (string) $request->query('status', self::OPEN);
        $this->status = in_array($status, [self::OPEN, self::OVERDUE, self::ALL, self::ARCHIVED], true) || TaskStatus::tryFrom($status) !== null ? $status : self::OPEN;
        $this->categoryId = $request->integer('category') ?: null;
        $this->priority = TaskPriority::tryFrom((string) $request->query('priority', ''));
        $assignee = (string) $request->query('assignee', '');
        $this->assignee = $assignee === self::UNASSIGNED || ctype_digit($assignee) ? $assignee : '';
        $this->today = CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->toDateString();
    }

    /**
     * Las que cumplen los filtros de categoría, prioridad y responsable, en cualquier estado. La usa
     * también el tablero.
     *
     * @return Builder<Task>
     */
    public function matching(): Builder
    {
        return Task::query()
            ->with(['category:id,name', 'location:id,name', 'assignee:id,name'])
            ->when($this->onlyAssignedTo !== null, fn ($query) => $query->where('assignee_id', $this->onlyAssignedTo))
            ->when($this->categoryId !== null, fn ($query) => $query->where('category_id', $this->categoryId))
            ->when($this->priority !== null, fn ($query) => $query->where('priority', $this->priority))
            ->when($this->assignee === self::UNASSIGNED, fn ($query) => $query->whereNull('assignee_id'))
            ->when(ctype_digit($this->assignee), fn ($query) => $query->where('assignee_id', (int) $this->assignee));
    }

    /**
     * @return Builder<Task>
     */
    public function query(): Builder
    {
        $query = $this->matching()
            ->when($this->status === self::ARCHIVED, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'));

        match ($this->status) {
            self::ALL, self::ARCHIVED => $query,
            self::OPEN => $query->where('status', '<>', TaskStatus::Done),
            self::OVERDUE => $query->where('status', '<>', TaskStatus::Done)->where('due_date', '<', $this->today),
            default => $query->where('status', $this->status),
        };

        if ($this->listing->search !== '') {
            $number = ltrim($this->listing->search, '# ');

            $query->where(function (Builder $where) use ($number): void {
                $this->listing->search($where, ['title', 'description']);

                // Hasta 9 cifras: más no entra en la columna y no hay tareas así.
                if (ctype_digit($number) && strlen($number) <= 9) {
                    $where->orWhere('number', (int) $number);
                }
            });
        }

        return $this->listing->sort($query)->orderByDesc('id');
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [
            ...$this->listing->filters(),
            'status' => $this->status,
            'category' => $this->categoryId,
            'priority' => $this->priority?->value,
            'assignee' => $this->assignee,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function statusOptions(): array
    {
        return [
            ['value' => self::OPEN, 'label' => __('Abiertas')],
            ['value' => self::OVERDUE, 'label' => __('Vencidas')],
            ...array_map(fn (TaskStatus $status): array => ['value' => $status->value, 'label' => $status->label()], TaskStatus::cases()),
            ['value' => self::ALL, 'label' => __('Todas')],
            ['value' => self::ARCHIVED, 'label' => __('Archivadas')],
        ];
    }

    public function exportTitle(): string
    {
        return __('Tareas');
    }

    public function exportFilters(): array
    {
        $category = $this->categoryId === null ? null : TaskCategory::query()->find($this->categoryId)?->name;
        $assignee = ctype_digit($this->assignee) ? User::query()->find((int) $this->assignee)?->name : null;

        $filters = [
            __('Estado: :status', ['status' => array_column(self::statusOptions(), 'label', 'value')[$this->status] ?? '']),
            $category === null ? null : __('Categoría: :name', ['name' => $category]),
            $this->priority === null ? null : __('Prioridad: :name', ['name' => $this->priority->label()]),
            $this->assignee === self::UNASSIGNED ? __('Sin responsable') : null,
            $assignee === null ? null : __('Responsable: :name', ['name' => $assignee]),
            $this->listing->search === '' ? null : __('Búsqueda: «:q»', ['q' => $this->listing->search]),
        ];

        return array_values(array_filter($filters, fn (mixed $filter): bool => is_string($filter)));
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('N.º')),
            new ExportColumn(__('Título')),
            new ExportColumn(__('Categoría')),
            new ExportColumn(__('Ubicación')),
            new ExportColumn(__('Responsable')),
            new ExportColumn(__('Prioridad')),
            new ExportColumn(__('Estado')),
            new ExportColumn(__('Vence'), ColumnType::Date),
            new ExportColumn(__('Creada'), ColumnType::DateTime),
            new ExportColumn(__('Finalizada'), ColumnType::DateTime),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->lazy(500) as $task) {
            yield [
                $task->label(),
                $task->title,
                $task->category?->name,
                $task->location?->name,
                $task->assignee?->name,
                $task->priority->label(),
                $task->status->label(),
                $task->due_date?->toDateString(),
                $task->created_at,
                $task->completed_at,
            ];
        }
    }
}
