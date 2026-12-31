<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\DocumentCategory;
use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Support\MeetingMinutesPdf;
use App\Modules\Community\Support\MeetingNotices;
use App\Modules\Community\Support\MeetingRoster;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * MT1 (COM-04): cierra una reunión convocada con su acta. Guarda lo que se escribió (desarrollo y
 * acuerdos), la asistencia y el resultado de sus votaciones tal como quedaron, arma el PDF, lo deja en
 * Documentos (actas) para los convocados y el directorio, y les avisa. Antes hay que cerrar las
 * votaciones de la reunión que sigan abiertas.
 */
final class CloseMeeting
{
    public const int MAX_MINUTES = 20000;

    public function __construct(
        private readonly MeetingRoster $roster,
        private readonly SaveDocument $documents,
        private readonly MeetingNotices $notices,
        private readonly TenantContext $tenant,
    ) {}

    /** @param  bool  $notify  la demo la cierra sin avisar */
    public function handle(Meeting $meeting, string $minutes, int $userId, bool $notify = true): Meeting
    {
        $minutes = trim($minutes);

        if ($meeting->status !== MeetingStatus::Called) {
            throw ValidationException::withMessages(['meeting' => __('Solo se cierra una reunión convocada.')]);
        }

        if ($meeting->starts_at === null || $meeting->starts_at->isFuture()) {
            throw ValidationException::withMessages(['meeting' => __('El acta se escribe cuando empezó la reunión.')]);
        }

        if ($minutes === '') {
            throw ValidationException::withMessages(['minutes' => __('Escribí el acta: lo que se trató y lo que se acordó.')]);
        }

        if (mb_strlen($minutes) > self::MAX_MINUTES) {
            throw ValidationException::withMessages(['minutes' => __('El acta es muy larga.')]);
        }

        if ($meeting->polls()->where('status', PollStatus::Open)->exists()) {
            throw ValidationException::withMessages(['meeting' => __('Cerrá primero las votaciones de la reunión que siguen abiertas.')]);
        }

        $path = tempnam(sys_get_temp_dir(), 'acta');

        try {
            $meeting = DB::transaction(function () use ($meeting, $minutes, $userId, $path, $notify): Meeting {
                $meeting = Meeting::query()->lockForUpdate()->findOrFail($meeting->id);

                if ($meeting->status !== MeetingStatus::Called) {
                    throw ValidationException::withMessages(['meeting' => __('Solo se cierra una reunión convocada.')]);
                }

                $meeting->forceFill([
                    'status' => MeetingStatus::Closed,
                    'closed_at' => now(),
                    'closed_by' => $userId,
                    'minutes' => $minutes,
                    'summary' => $this->summary($meeting),
                ]);

                file_put_contents((string) $path, MeetingMinutesPdf::render($meeting)->output());

                $document = $this->documents->handle(null, [
                    'title' => __('Acta: :title', ['title' => $meeting->title]),
                    'category' => DocumentCategory::Minutes,
                    'roles' => array_map(fn (CondominiumRole $role): string => $role->value, $meeting->audience->byUnit()
                        ? [CondominiumRole::Owner, CondominiumRole::Board]
                        : [CondominiumRole::Owner, CondominiumRole::Tenant, CondominiumRole::Board]),
                ], ['file' => new SplFileInfo((string) $path), 'name' => 'acta-'.$meeting->starts_at?->format('Y-m-d').'-'.$meeting->id.'.pdf'], $userId);

                $meeting->document_id = $document->id;
                $meeting->save();

                if ($notify) {
                    $this->tenant->afterCommit(fn () => $this->notices->minutes($meeting));
                }

                return $meeting;
            });
        } finally {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }
        }

        return $meeting;
    }

    /**
     * La asistencia (quiénes estuvieron, con el poder si lo hubo) y las votaciones cerradas de la
     * reunión, tal como quedan en el acta.
     *
     * @return array<string, mixed>
     */
    private function summary(Meeting $meeting): array
    {
        $attendance = $this->roster->attendance($meeting);

        return [
            'attendance' => [
                'present' => $attendance['present'],
                'eligible' => $attendance['eligible'],
                'units_percent' => $attendance['units_percent'],
                'aliquot_percent' => $attendance['aliquot_percent'],
                'quorum_percent' => $meeting->quorum_percent,
                'quorum_basis' => $meeting->quorum_basis->value,
                'quorum_reached' => $attendance['quorum_reached'],
                'list' => array_values(array_map(
                    fn (array $row): array => ['label' => $row['label'], 'proxy' => $row['proxy'], 'joined' => $row['source'] === 'joined'],
                    array_filter($attendance['list'], fn (array $row): bool => $row['present']),
                )),
            ],
            'polls' => array_values($meeting->polls()->where('status', PollStatus::Closed)->get()->map(fn (Poll $poll): array => [
                'title' => $poll->title,
                'mode_label' => $poll->mode->label(),
                'options' => array_map(fn (array $option): array => ['label' => $option['label'], 'votes' => $option['votes'], 'percent' => $option['percent']], $poll->results['options'] ?? []),
                'participation' => $poll->results['participation'] ?? 0,
                'quorum_reached' => $poll->results['quorum_reached'] ?? true,
            ])->all()),
        ];
    }
}
