<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\AlarmStatus;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Support\AlarmNotices;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * AL1 (ACC-18): se cierra una alarma abierta con lo que pasó. Si nadie la había tomado, quien la
 * cierra figura también como quien la atendió.
 */
final class CloseAlarm
{
    public function __construct(private readonly AlarmNotices $notices, private readonly TenantContext $tenant) {}

    public function handle(Alarm $alarm, int $userId, string $resolution): Alarm
    {
        return DB::transaction(function () use ($alarm, $userId, $resolution): Alarm {
            $locked = Alarm::query()->whereKey($alarm->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isOpen()) {
                throw ValidationException::withMessages(['resolution' => __('La alarma ya está :status.', ['status' => mb_strtolower($locked->status->label())])]);
            }

            $locked->forceFill([
                'status' => AlarmStatus::Closed,
                'attended_at' => $locked->attended_at ?? now(),
                'attended_by' => $locked->attended_by ?? $userId,
                'closed_at' => now(),
                'closed_by' => $userId,
                'resolution' => $resolution,
            ])->save();
            $this->tenant->afterCommit(fn () => $this->notices->closed($locked->load(['user', 'closer'])));

            return $locked;
        });
    }
}
