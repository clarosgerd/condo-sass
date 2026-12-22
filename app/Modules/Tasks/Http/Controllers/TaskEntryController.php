<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tasks\Actions\AddAttachment;
use App\Modules\Tasks\Actions\AddComment;
use App\Modules\Tasks\Actions\DeleteAttachment;
use App\Modules\Tasks\Actions\DeleteComment;
use App\Modules\Tasks\Http\Requests\AttachmentRequest;
use App\Modules\Tasks\Http\Requests\CommentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Models\TaskComment;
use App\Modules\Tasks\Support\TaskFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * S1 y S2 (TAR-04, TAR-05): los adjuntos y los comentarios de una tarea. La autorización va en cada
 * ruta (`can:`), y cada adjunto o comentario tiene que ser de la tarea de la ruta.
 */
final class TaskEntryController extends Controller
{
    public function storeAttachment(AttachmentRequest $request, Task $task, AddAttachment $add): RedirectResponse
    {
        $file = $request->upload();
        $add->handle($task, $file, $file->getClientOriginalName(), $request->user()?->id);

        return to_route('condominium.tasks.show', $task);
    }

    public function showAttachment(Task $task, TaskAttachment $attachment): StreamedResponse
    {
        return self::file($attachment);
    }

    public function destroyAttachment(Task $task, TaskAttachment $attachment, DeleteAttachment $delete): RedirectResponse
    {
        $delete->handle($attachment);

        return to_route('condominium.tasks.show', $task);
    }

    public function storeComment(CommentRequest $request, Task $task, AddComment $add): RedirectResponse
    {
        $add->handle($task, $request->string('body')->toString(), $request->user()?->id);

        return to_route('condominium.tasks.show', $task);
    }

    public function destroyComment(Task $task, TaskComment $comment, DeleteComment $delete): RedirectResponse
    {
        $delete->handle($comment);

        return to_route('condominium.tasks.show', $task);
    }

    /** El archivo: lo que el navegador muestra se abre ahí; lo demás se descarga. */
    public static function file(TaskAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk(TaskFiles::DISK);
        abort_unless($disk->exists($attachment->file_path), 404);
        $headers = ['Content-Type' => $attachment->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600'];

        return in_array($attachment->mime_type, TaskFiles::INLINE, true)
            ? $disk->response($attachment->file_path, $attachment->file_name, $headers)
            : $disk->download($attachment->file_path, $attachment->file_name, $headers);
    }
}
