<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Community\Actions\CallMeeting;
use App\Modules\Community\Actions\CancelMeeting;
use App\Modules\Community\Actions\CloseMeeting;
use App\Modules\Community\Actions\JoinMeeting;
use App\Modules\Community\Actions\MarkAttendance;
use App\Modules\Community\Actions\SaveMeeting;
use App\Modules\Community\Actions\UnmarkAttendance;
use App\Modules\Community\Enums\MeetingAudience;
use App\Modules\Community\Enums\MeetingModality;
use App\Modules\Community\Enums\MeetingQuorumBasis;
use App\Modules\Community\Http\Requests\MeetingRequest;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MeetingAttendance;
use App\Modules\Community\Support\MeetingView;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * MT1 (COM-04): reuniones. La administración y el directorio las convocan, corrigen la asistencia y
 * escriben el acta; los residentes entran con «Unirme». La autorización va en cada ruta (`can:`).
 */
final class MeetingController extends Controller
{
    public function index(Request $request, MeetingView $view): Response
    {
        $user = $this->user($request);

        return Inertia::render('condominium/community/meetings/index', [
            'meetings' => array_values(MeetingView::query($user)->get()->map(fn (Meeting $meeting): array => $view->summary($meeting, $user))->all()),
            'can' => ['create' => Gate::allows('create', Meeting::class)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('condominium/community/meetings/form', ['meeting' => null, ...$this->choices()]);
    }

    public function store(MeetingRequest $request, SaveMeeting $save): RedirectResponse
    {
        $meeting = $save->handle(null, $request->meetingData(), $this->user($request)->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Borrador guardado. Revisalo y convocá cuando esté listo.')]);

        return to_route('condominium.community.meetings.show', $meeting->id);
    }

    public function show(Request $request, Meeting $meeting, MeetingView $view): Response
    {
        return Inertia::render('condominium/community/meetings/show', ['meeting' => $view->detail($meeting, $this->user($request))]);
    }

    public function edit(Meeting $meeting, DescribeActiveCondominium $condominium): Response
    {
        $timezone = $condominium->handle()['timezone'];

        return Inertia::render('condominium/community/meetings/form', [
            'meeting' => [
                'id' => $meeting->id,
                'status' => $meeting->status->value,
                'title' => $meeting->title,
                'agenda' => $meeting->agenda,
                'audience' => $meeting->audience->value,
                'modality' => $meeting->modality->value,
                // Hora de pared del condominio, para el campo datetime-local.
                'starts_at' => $meeting->starts_at?->copy()->setTimezone($timezone)->format('Y-m-d\TH:i'),
                'duration_minutes' => $meeting->duration_minutes,
                'location' => $meeting->location,
                'link' => $meeting->link,
                'quorum_basis' => $meeting->quorum_basis->value,
                'quorum_percent' => $meeting->quorum_percent,
            ],
            ...$this->choices(),
        ]);
    }

    public function update(MeetingRequest $request, Meeting $meeting, SaveMeeting $save): RedirectResponse
    {
        $save->handle($meeting, $request->meetingData(), $this->user($request)->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reunión guardada.')]);

        return to_route('condominium.community.meetings.show', $meeting->id);
    }

    public function call(Request $request, Meeting $meeting, CallMeeting $call): RedirectResponse
    {
        $call->handle($meeting, $this->user($request)->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reunión convocada. Les avisamos a los convocados.')]);

        return back(fallback: route('condominium.community.meetings.show', $meeting->id));
    }

    public function cancel(Meeting $meeting, CancelMeeting $cancel): RedirectResponse
    {
        $cancel->handle($meeting);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reunión cancelada.')]);

        return to_route('condominium.community.meetings.index');
    }

    /** «Unirme»: registra la asistencia y lleva a la sala (fuera de la app). */
    public function join(Request $request, Meeting $meeting, JoinMeeting $join): SymfonyResponse
    {
        return Inertia::location($join->handle($meeting, $this->user($request)->id));
    }

    public function mark(Request $request, Meeting $meeting, MarkAttendance $mark): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'proxy' => ['nullable', 'string', 'max:150'],
        ]);
        $mark->handle(
            $meeting,
            isset($data['unit_id']) ? (int) $data['unit_id'] : null,
            isset($data['user_id']) ? (int) $data['user_id'] : null,
            isset($data['proxy']) ? (string) $data['proxy'] : null,
            $this->user($request)->id,
        );

        return back(fallback: route('condominium.community.meetings.show', $meeting->id));
    }

    public function unmark(Meeting $meeting, MeetingAttendance $attendance, UnmarkAttendance $unmark): RedirectResponse
    {
        $unmark->handle($meeting, $attendance);

        return back(fallback: route('condominium.community.meetings.show', $meeting->id));
    }

    public function close(Request $request, Meeting $meeting, CloseMeeting $close): RedirectResponse
    {
        $data = $request->validate(['minutes' => ['required', 'string', 'max:'.CloseMeeting::MAX_MINUTES]], [], ['minutes' => __('acta')]);
        $close->handle($meeting, (string) $data['minutes'], $this->user($request)->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Acta lista: quedó en Documentos y les avisamos a los convocados.')]);

        return back(fallback: route('condominium.community.meetings.show', $meeting->id));
    }

    /**
     * @return array{audiences: list<array{value: string, label: string, description: string}>, modalities: list<array{value: string, label: string}>, quorum_bases: list<array{value: string, label: string}>}
     */
    private function choices(): array
    {
        return ['audiences' => MeetingAudience::options(), 'modalities' => MeetingModality::options(), 'quorum_bases' => MeetingQuorumBasis::options()];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
