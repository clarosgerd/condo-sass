<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tasks\Actions\ArchiveRequest;
use App\Modules\Tasks\Actions\LinkRequest;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Support\Entries;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T2 (TAR-07): la bandeja de solicitudes. La administración las convierte en tarea, las une a una que
 * ya existe o las archiva con un motivo. El directorio las mira sin ver quién las envió. La
 * autorización va en cada ruta (`can:`).
 */
final class RequestInboxController extends Controller
{
    private const string PENDING = 'pending';

    public function index(Request $request): Response
    {
        $listing = Listing::fromRequest($request, ['created_at' => 'created_at'], defaultSort: 'created_at', defaultDirection: 'desc');
        $options = [self::PENDING => __('Pendientes'), 'linked' => __('Con tarea'), 'archived' => __('Archivadas'), 'all' => __('Todas')];
        $status = (string) $request->query('status', self::PENDING);
        $status = isset($options[$status]) ? $status : self::PENDING;

        $query = ResidentRequest::query()->with(['category:id,name', 'location:id,name', 'user:id,name', 'task'])
            ->when($status === self::PENDING, fn ($query) => $query->whereNull('task_id')->whereNull('archived_at'))
            ->when($status === 'linked', fn ($query) => $query->whereNotNull('task_id'))
            ->when($status === 'archived', fn ($query) => $query->whereNotNull('archived_at'));
        $listing->search($query, ['title', 'description']);
        $listing->sort($query)->orderByDesc('id');
        $names = Gate::allows('create', Task::class);

        return Inertia::render('condominium/tasks/requests/index', [
            'requests' => $listing->paginate($query)->through(fn (ResidentRequest $item): array => self::present($item, $names)),
            'filters' => [...$listing->filters(), 'status' => $status],
            'statuses' => array_map(fn (string $value, mixed $label): array => ['value' => $value, 'label' => $label], array_keys($options), $options),
            'pending' => self::pending(),
            'can' => ['view_all' => true, 'create' => $names],
        ]);
    }

    public function show(ResidentRequest $residentRequest, ListResidentUnits $units): Response
    {
        $resolves = Gate::allows('resolve', $residentRequest);

        return Inertia::render('condominium/tasks/requests/show', [
            'request' => [
                ...self::present($residentRequest, $resolves),
                'description' => $residentRequest->description,
                'archive_reason' => $residentRequest->archive_reason,
                'units' => $resolves && $residentRequest->user_id !== null ? array_column($units->handle($residentRequest->user_id), 'code') : [],
            ],
            'attachments' => Entries::attachments($residentRequest),
            'limits' => Entries::limits(),
            // Para unirla: las abiertas, primero las de la misma categoría.
            'tasks' => $resolves ? Task::query()->whereNull('archived_at')->where('status', '<>', TaskStatus::Done)
                ->whereKeyNot($residentRequest->task_id ?? 0)
                ->orderByRaw('category_id = ? desc', [$residentRequest->category_id])->orderByDesc('id')->limit(200)->get()
                ->map(fn (Task $task): array => ['value' => (string) $task->id, 'label' => $task->label().' · '.$task->title])->values() : [],
            'can' => ['resolve' => $resolves],
        ]);
    }

    public function link(Request $request, ResidentRequest $residentRequest, LinkRequest $link): RedirectResponse
    {
        $request->validate(['task_id' => ['required', 'integer']], attributes: ['task_id' => __('tarea')]);
        $task = Task::query()->findOrFail($request->integer('task_id'));
        $link->handle($residentRequest, $task, $request->user()?->id);

        return $this->toRequest($residentRequest, __('Solicitud unida a la tarea :number.', ['number' => $task->label()]));
    }

    public function archive(Request $request, ResidentRequest $residentRequest, ArchiveRequest $archive): RedirectResponse
    {
        $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => __('motivo')]);
        $archive->handle($residentRequest, $request->string('reason')->toString(), $request->user()?->id);

        return $this->toRequest($residentRequest, __('Solicitud archivada.'));
    }

    /** Cuántas esperan respuesta, para la pestaña. */
    public static function pending(): int
    {
        return ResidentRequest::query()->whereNull('task_id')->whereNull('archived_at')->count();
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(ResidentRequest $request, bool $names): array
    {
        return [
            'id' => $request->id,
            'title' => $request->title,
            'category' => $request->category?->name,
            'location' => $request->location?->name,
            'user' => $names ? $request->user?->name : null,
            'created_at' => $request->created_at?->toIso8601String(),
            'status_label' => $request->status()->label(),
            'task' => $request->task === null ? null : ['id' => $request->task->id, 'number' => $request->task->label(), 'title' => $request->task->title],
        ];
    }

    private function toRequest(ResidentRequest $request, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('condominium.tasks.requests.show', $request);
    }
}
