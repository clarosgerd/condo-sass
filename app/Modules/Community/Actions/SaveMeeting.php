<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\MeetingAudience;
use App\Modules\Community\Enums\MeetingModality;
use App\Modules\Community\Enums\MeetingQuorumBasis;
use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Support\MeetingNotices;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * MT1 (COM-04): crea o cambia una reunión. Se edita en borrador y también convocada (el link suele
 * llegar después), pero convocada no cambia a quién se convoca. Si cambia la fecha de una convocada,
 * se avisa de nuevo y vuelve a salir el recordatorio.
 */
final class SaveMeeting
{
    public function __construct(private readonly MeetingNotices $notices, private readonly TenantContext $tenant) {}

    /**
     * @param  array{title: string, agenda: string|null, audience: MeetingAudience, modality: MeetingModality, starts_at: CarbonImmutable|null, duration_minutes: int, location: string|null, link: string|null, quorum_basis: MeetingQuorumBasis, quorum_percent: int|null}  $data
     */
    public function handle(?Meeting $meeting, array $data, int $userId): Meeting
    {
        if ($meeting !== null && ! in_array($meeting->status, [MeetingStatus::Draft, MeetingStatus::Called], true)) {
            throw ValidationException::withMessages(['title' => __('Una reunión con acta o cancelada no se edita.')]);
        }

        $called = $meeting?->status === MeetingStatus::Called;

        if ($called && $data['audience'] !== $meeting->audience) {
            throw ValidationException::withMessages(['audience' => __('Ya está convocada: no se cambia a quién se convoca.')]);
        }

        if ($called) {
            CallMeeting::assertReady($data['modality'], $data['starts_at'], $data['agenda'], $data['location'], $data['link']);
        }

        $moved = $called && $data['starts_at'] !== null && ! $meeting->starts_at?->equalTo($data['starts_at']);

        return DB::transaction(function () use ($meeting, $data, $userId, $moved): Meeting {
            $meeting ??= new Meeting;
            $meeting->fill([
                'title' => $data['title'],
                'agenda' => $data['agenda'],
                'audience' => $data['audience'],
                'modality' => $data['modality'],
                'starts_at' => $data['starts_at'],
                'duration_minutes' => $data['duration_minutes'],
                'location' => $data['modality']->hasPlace() ? $data['location'] : null,
                'link' => $data['modality']->hasLink() ? $data['link'] : null,
                'quorum_basis' => $data['quorum_basis'],
                'quorum_percent' => $data['audience']->byUnit() ? $data['quorum_percent'] : null,
            ]);
            $meeting->created_by ??= $userId;

            if ($moved) {
                $meeting->reminded_at = null;
            }

            $meeting->save();

            if ($moved) {
                $this->tenant->afterCommit(fn () => $this->notices->called($meeting));
            }

            return $meeting;
        });
    }
}
