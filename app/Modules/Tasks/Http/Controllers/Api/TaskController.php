<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Tasks\Actions\AddAttachment;
use App\Modules\Tasks\Actions\AddComment;
use App\Modules\Tasks\Actions\ChangeTaskStatus;
use App\Modules\Tasks\Actions\DeleteAttachment;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Http\Controllers\SignedAttachmentController;
use App\Modules\Tasks\Http\Requests\AttachmentRequest;
use App\Modules\Tasks\Http\Requests\CommentRequest;
use App\Modules\Tasks\Http\Requests\TaskStatusRequest;
use App\Modules\Tasks\Http\Resources\TaskResource;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskAttachment;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * T4 (TAR-01, TAR-04, TAR-05): las tareas para quien trabaja en ellas. Mantenimiento ve solo las que
 * tiene asignadas. Crearlas, editarlas y responder solicitudes se hace en la web.
 */
#[Group('Tareas y solicitudes', weight: 6)]
final class TaskController extends Controller
{
    /**
     * Tareas sin archivar, de la más nueva a la más vieja.
     */
    #[QueryParameter('status', description: 'open (por defecto), all, new, in_progress, in_review o done.', type: 'string', default: 'open')]
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request): AnonymousResourceCollection
    {
        $asked = (string) $request->query('status', 'open');
        $status = TaskStatus::tryFrom($asked);

        return TaskResource::collection(Task::query()->whereNull('archived_at')
            ->when(! Gate::allows('viewAll', Task::class), fn ($query) => $query->where('assignee_id', $request->user()?->getAuthIdentifier()))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($status === null && $asked !== 'all', fn ($query) => $query->where('status', '<>', TaskStatus::Done))
            ->with(['category', 'location', 'assignee', 'attachments', 'comments.user', 'requests.attachments'])->orderByDesc('id')
            ->cursorPaginate(max(1, min(100, (int) $request->query('limit', '20'))))->withQueryString());
    }

    /**
     * Una tarea.
     */
    public function show(Task $task): TaskResource
    {
        return new TaskResource($task);
    }

    /**
     * Cambiar el estado, a uno de los que vienen en `statuses`.
     */
    public function status(TaskStatusRequest $request, Task $task, ChangeTaskStatus $change): TaskResource
    {
        return new TaskResource($change->handle($task, $request->status(), $request->user()?->id));
    }

    /**
     * Comentar.
     */
    public function comment(CommentRequest $request, Task $task, AddComment $add): TaskResource
    {
        $add->handle($task, $request->string('body')->toString(), $request->user()?->id);

        return new TaskResource($task);
    }

    /**
     * Agregar una foto o un archivo.
     */
    public function attach(AttachmentRequest $request, Task $task, AddAttachment $add): TaskResource
    {
        $file = $request->upload();
        $add->handle($task, $file, $file->getClientOriginalName(), $request->user()?->id);

        return new TaskResource($task);
    }

    /**
     * Ver un archivo de una tarea o de una solicitud (URL firmada).
     */
    public function download(TaskAttachment $attachment): JsonResponse
    {
        return response()->json(['data' => SignedAttachmentController::url($attachment)]);
    }

    /**
     * Borrar un archivo propio.
     */
    public function destroyAttachment(TaskAttachment $attachment, DeleteAttachment $delete): Response
    {
        $delete->handle($attachment);

        return response()->noContent();
    }
}
