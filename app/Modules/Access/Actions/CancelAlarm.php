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
 * AL1 (ACC-18): quien activó la alarma avisa que fue sin querer, mientras siga abierta. Portería y la
 * administración se enteran.
 */
final class CancelAlarm
{
    public function __construct(private readonly AlarmNotices $notices, private readonly TenantContext $tenant) {}

    public function handle(Alarm $alarm): Alarm
    {
        return DB::transaction(function () use ($alarm): Alarm {
            $locked = Alarm::query()->whereKey($alarm->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isOpen()) {
                throw ValidationException::withMessages(['alarm' => __('La alarma ya está :status.', ['status' => mb_strtolower($locked->status->label())])]);
            }

            $locked->forceFill(['status' => AlarmStatus::Cancelled, 'cancelled_at' => now()])->save();
            $this->tenant->afterCommit(fn () => $this->notices->cancelled($locked->load('user')));

            return $locked;
        });
    }
}
