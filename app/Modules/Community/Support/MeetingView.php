<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Models\User;
use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MeetingAttendance;
use App\Modules\Community\Models\Poll;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * MT1 (COM-04): qué ve cada uno de una reunión. El link de la sala no se muestra: se entra con
 * «Unirme», que registra la asistencia. Quien administra ve la lista de asistencia y la corrige; los
 * demás, el total y si hubo quórum.
 */
final class MeetingView
{
    public const int LIMIT = 100;

    public function __construct(private readonly MeetingRoster $roster) {}

    /**
     * @return Builder<Meeting>
     */
    public static function query(User $viewer): Builder
    {
        $manages = Gate::forUser($viewer)->allows('manage', Meeting::class);

        return Meeting::query()
            ->when(! $manages, fn ($query) => $query->whereIn('status', [MeetingStatus::Called, MeetingStatus::Closed]))
            ->orderByRaw("CASE status WHEN 'called' THEN 0 WHEN 'draft' THEN 1 WHEN 'closed' THEN 2 ELSE 3 END")
            ->orderByRaw('CASE WHEN status = ? THEN starts_at END ASC', [MeetingStatus::Called->value])
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT);
    }

    /**
     * @return array{id: int, title: string, audience: string, audience_label: string, modality: string, modality_label: string, status: string, status_label: string, starts_at: string|null, ends_at: string|null, location: string|null, invited: bool, joinable: bool}
     */
    public function summary(Meeting $meeting, User $viewer): array
    {
        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'audience' => $meeting->audience->value,
            'audience_label' => $meeting->audience->label(),
            'modality' => $meeting->modality->value,
            'modality_label' => $meeting->modality->label(),
            'status' => $meeting->status->value,
            'status_label' => $meeting->status->label(),
            'starts_at' => $meeting->starts_at?->toIso8601String(),
            'ends_at' => $meeting->endsAt()?->toIso8601String(),
            'location' => $meeting->location,
            'invited' => $this->invited($meeting, $viewer),
            'joinable' => $meeting->joinable() && Gate::forUser($viewer)->allows('join', $meeting),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Meeting $meeting, User $viewer): array
    {
        $gate = Gate::forUser($viewer);
        $manages = $gate->allows('manage', $meeting);
        $showAttendance = in_array($meeting->status, [MeetingStatus::Called, MeetingStatus::Closed], true);
        $attendance = $showAttendance && $meeting->status === MeetingStatus::Called ? $this->roster->attendance($meeting) : null;
        $closed = $meeting->summary['attendance'] ?? null;
        $document = $meeting->document_id ? Document::query()->find($meeting->document_id) : null;

        return [
            ...$this->summary($meeting, $viewer),
            'audience_description' => $meeting->audience->description(),
            'duration_minutes' => $meeting->duration_minutes,
            'agenda' => $meeting->agendaItems(),
            'quorum_percent' => $meeting->quorum_percent,
            'quorum_basis' => $meeting->quorum_basis->value,
            'quorum_basis_label' => $meeting->quorum_basis->label(),
            'mine' => $this->mine($meeting, $viewer),
            'attendance' => match (true) {
                $attendance !== null => [
                    'present' => $attendance['present'],
                    'eligible' => $attendance['eligible'],
                    'units_percent' => $attendance['units_percent'],
                    'aliquot_percent' => $attendance['aliquot_percent'],
                    'quorum_reached' => $attendance['quorum_reached'],
                    'list' => $manages ? $attendance['list'] : null,
                ],
                is_array($closed) => [
                    'present' => $closed['present'],
                    'eligible' => $closed['eligible'],
                    'units_percent' => $closed['units_percent'],
                    'aliquot_percent' => $closed['aliquot_percent'],
                    'quorum_reached' => $closed['quorum_reached'],
                    'list' => null,
                ],
                default => null,
            },
            'polls' => array_values($meeting->polls()->get()
                ->filter(fn (Poll $poll): bool => $gate->allows('view', $poll))
                ->map(fn (Poll $poll): array => ['id' => $poll->id, 'title' => $poll->title, 'status' => $poll->status->value, 'status_label' => $poll->status->label()])->all()),
            'minutes' => $meeting->status === MeetingStatus::Closed ? $meeting->minutes : null,
            'document_id' => $document !== null && $gate->allows('view', $document) ? $document->id : null,
            'can' => [
                'update' => $gate->allows('update', $meeting),
                'call' => $gate->allows('call', $meeting),
                'cancel' => $gate->allows('cancel', $meeting),
                'close' => $gate->allows('close', $meeting),
                'attendance' => $gate->allows('attendance', $meeting),
                'create_poll' => $gate->allows('create', Poll::class) && $gate->allows('update', $meeting),
            ],
        ];
    }

    /**
     * Si al usuario lo convocan y si ya quedó presente: en una asamblea, por cuáles viviendas.
     *
     * @return array{invited: bool, units: list<array{id: int, code: string, present: bool}>, present: bool}
     */
    public function mine(Meeting $meeting, User $viewer): array
    {
        if ($meeting->audience->byUnit()) {
            $units = $this->roster->unitsOf($viewer->id);
            $present = $units === [] ? [] : MeetingAttendance::query()->where('meeting_id', $meeting->id)
                ->whereIn('unit_id', array_column($units, 'id'))->pluck('unit_id')->map(fn ($id): int => (int) $id)->all();
            $rows = array_map(fn (array $unit): array => ['id' => $unit['id'], 'code' => $unit['code'], 'present' => in_array($unit['id'], $present, true)], $units);

            return ['invited' => $rows !== [], 'units' => $rows, 'present' => $present !== []];
        }

        $invited = $this->roster->isResident($viewer->id);

        return [
            'invited' => $invited,
            'units' => [],
            'present' => $invited && MeetingAttendance::query()->where('meeting_id', $meeting->id)->where('user_id', $viewer->id)->exists(),
        ];
    }

    private function invited(Meeting $meeting, User $viewer): bool
    {
        return $meeting->audience->byUnit() ? $this->roster->unitsOf($viewer->id) !== [] : $this->roster->isResident($viewer->id);
    }
}
