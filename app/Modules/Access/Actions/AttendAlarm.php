<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\AlarmStatus;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Support\AlarmNotices;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * AL1 (ACC-18): portería o la administración toma una alarma activa, y quien la activó se entera.
 * Si ya la tomó otro, queda como estaba: el primero que la toma figura.
 */
final class AttendAlarm
{
    public function __construct(private readonly AlarmNotices $notices, private readonly TenantContext $tenant) {}

    public function handle(Alarm $alarm, int $userId): Alarm
    {
        return DB::transaction(function () use ($alarm, $userId): Alarm {
            $locked = Alarm::query()->whereKey($alarm->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AlarmStatus::Active) {
                return $locked;
            }

            $locked->forceFill(['status' => AlarmStatus::Attended, 'attended_at' => now(), 'attended_by' => $userId])->save();
            $this->tenant->afterCommit(fn () => $this->notices->attended($locked->load(['user', 'attendant'])));

            return $locked;
        });
    }
}
