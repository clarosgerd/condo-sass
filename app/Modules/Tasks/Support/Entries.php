<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

use App\Modules\Tasks\Actions\AddAttachment;
use App\Modules\Tasks\Http\Requests\AttachmentRequest;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Models\TaskComment;
use Illuminate\Support\Facades\Gate;

/**
 * @internal S1, S2 y T1: cómo se muestran los adjuntos y los comentarios.
 */
final class Entries
{
    /**
     * En los de una solicitud, user va vacío: no dice quién la envió.
     *
     * @return list<array{id: int, file_name: string, file_size: int, is_image: bool, user: string|null, created_at: string|null, can_delete: bool}>
     */
    public static function attachments(Task|ResidentRequest $owner): array
    {
        return array_values($owner->attachments->map(function (TaskAttachment $attachment) use ($owner): array {
            $attachment->setRelation($owner instanceof Task ? 'task' : 'request', $owner);

            return [
                'id' => $attachment->id,
                'file_name' => $attachment->file_name,
                'file_size' => $attachment->file_size,
                'is_image' => str_starts_with($attachment->mime_type, 'image/'),
                'user' => $owner instanceof Task ? $attachment->user?->name : null,
                'created_at' => $attachment->created_at?->toIso8601String(),
                'can_delete' => Gate::allows('delete', $attachment),
            ];
        })->all());
    }

    /**
     * @return list<array{id: int, body: string, user: string|null, created_at: string|null, can_delete: bool}>
     */
    public static function comments(Task $task): array
    {
        return array_values($task->comments->map(fn (TaskComment $comment): array => [
            'id' => $comment->id,
            'body' => $comment->body,
            'user' => $comment->user?->name,
            'created_at' => $comment->created_at?->toIso8601String(),
            'can_delete' => Gate::allows('delete', $comment->setRelation('task', $task)),
        ])->all());
    }

    /**
     * @return array{files: int, mimes: string, max_kb: int}
     */
    public static function limits(): array
    {
        return ['files' => AddAttachment::MAX, 'mimes' => AttachmentRequest::MIMES, 'max_kb' => AttachmentRequest::FILE_MAX_KB];
    }
}
