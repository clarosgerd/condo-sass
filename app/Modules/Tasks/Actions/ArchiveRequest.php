<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\ResidentRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * T2 (TAR-07): cierra una solicitud sin hacer una tarea. El motivo lo lee quien la envió.
 */
final class ArchiveRequest
{
    public function handle(ResidentRequest $request, string $reason, ?int $userId): void
    {
        if ($request->task_id !== null) {
            throw ValidationException::withMessages(['reason' => __('Esa solicitud ya tiene una tarea.')]);
        }

        $now = CarbonImmutable::now();
        $request->forceFill([
            'archived_at' => $now, 'archive_reason' => trim($reason), 'resolved_by' => $userId, 'resolved_at' => $now,
        ])->save();
    }
}
