<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Support\MeetingNotices;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * MT1 (COM-04): cancela una reunión en borrador o convocada. Si estaba convocada, se avisa a los
 * convocados. Sus votaciones quedan como estén.
 */
final class CancelMeeting
{
    public function __construct(private readonly MeetingNotices $notices, private readonly TenantContext $tenant) {}

    public function handle(Meeting $meeting): Meeting
    {
        if (! in_array($meeting->status, [MeetingStatus::Draft, MeetingStatus::Called], true)) {
            throw ValidationException::withMessages(['meeting' => __('Esa reunión ya terminó.')]);
        }

        $wasCalled = $meeting->status === MeetingStatus::Called;

        return DB::transaction(function () use ($meeting, $wasCalled): Meeting {
            $meeting->forceFill(['status' => MeetingStatus::Cancelled, 'cancelled_at' => now()])->save();

            if ($wasCalled) {
                $this->tenant->afterCommit(fn () => $this->notices->cancelled($meeting));
            }

            return $meeting;
        });
    }
}
