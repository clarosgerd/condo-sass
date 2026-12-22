<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Support\TaskFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * S1 (TAR-04): agrega un archivo a una tarea o a una solicitud, hasta MAX en cada una. El tipo y el tamaño los revisa quien
 * recibe el archivo.
 */
final class AddAttachment
{
    public const int MAX = 6;

    public function handle(Task|ResidentRequest $owner, SplFileInfo $file, string $name, ?int $userId): TaskAttachment
    {
        $stored = TaskFiles::store($file, $name, $owner->condominium_id);

        try {
            return DB::transaction(function () use ($owner, $stored, $name, $userId): TaskAttachment {
                // Bloquea la tarea o la solicitud: dos subidas a la vez no pasan del máximo.
                $owner->newQuery()->whereKey($owner->id)->lockForUpdate()->firstOrFail();

                if ($owner->attachments()->count() >= self::MAX) {
                    throw ValidationException::withMessages(['file' => __('Ya hay :max archivos: borrá uno para subir otro.', ['max' => self::MAX])]);
                }

                $attachment = new TaskAttachment([...$stored, 'file_name' => mb_substr($name, 0, 255)]);
                $attachment->forceFill([$owner instanceof Task ? 'task_id' : 'request_id' => $owner->id, 'user_id' => $userId])->save();

                return $attachment;
            });
        } catch (Throwable $exception) {
            TaskFiles::delete($stored['file_path']);

            throw $exception;
        }
    }
}
