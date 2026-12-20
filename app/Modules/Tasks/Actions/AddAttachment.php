<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Support\TaskFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * S1 (TAR-04): agrega un archivo a la tarea, hasta MAX por tarea. El tipo y el tamaño los revisa quien
 * recibe el archivo.
 */
final class AddAttachment
{
    public const int MAX = 6;

    public function handle(Task $task, SplFileInfo $file, string $name, ?int $userId): TaskAttachment
    {
        $stored = TaskFiles::store($file, $name, $task->condominium_id);

        try {
            return DB::transaction(function () use ($task, $stored, $name, $userId): TaskAttachment {
                // Bloquea la tarea: dos subidas a la vez no pasan del máximo.
                Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

                if ($task->attachments()->count() >= self::MAX) {
                    throw ValidationException::withMessages(['file' => __('La tarea ya tiene :max archivos: borrá uno para subir otro.', ['max' => self::MAX])]);
                }

                $attachment = new TaskAttachment([...$stored, 'file_name' => mb_substr($name, 0, 255)]);
                $attachment->forceFill(['task_id' => $task->id, 'user_id' => $userId])->save();

                return $attachment;
            });
        } catch (Throwable $exception) {
            TaskFiles::delete($stored['file_path']);

            throw $exception;
        }
    }
}
