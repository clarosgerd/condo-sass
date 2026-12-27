<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Community\Actions\CancelPoll;
use App\Modules\Community\Actions\CastVote;
use App\Modules\Community\Actions\ClosePoll;
use App\Modules\Community\Actions\OpenPoll;
use App\Modules\Community\Actions\SavePoll;
use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Enums\PollMode;
use App\Modules\Community\Http\Requests\PollRequest;
use App\Modules\Community\Http\Requests\VoteRequest;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Support\PollView;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * VT1 (COM-03): votaciones y encuestas. La administración y el directorio las arman y abren; los
 * residentes votan. La autorización va en cada ruta (`can:`).
 */
final class PollController extends Controller
{
    public function index(Request $request, PollView $view): Response
    {
        $user = $this->user($request);

        return Inertia::render('condominium/community/polls/index', [
            'polls' => array_values(PollView::query($user)->get()->map(fn (Poll $poll): array => $view->summary($poll, $user))->all()),
            'can' => ['create' => Gate::allows('create', Poll::class)],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('condominium/community/polls/form', [
            'poll' => null,
            'modes' => PollMode::options(),
            'meetings' => $this->meetings(),
            // MT1: «Nueva votación» desde una reunión la trae elegida.
            'meeting_id' => $request->integer('reunion') ?: null,
        ]);
    }

    public function store(PollRequest $request, SavePoll $save): RedirectResponse
    {
        $poll = $save->handle(null, $request->pollData(), $this->user($request)->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Borrador guardado. Revisalo y abrilo cuando esté listo.')]);

        return to_route('condominium.community.polls.show', $poll->id);
    }

    public function show(Request $request, Poll $poll, PollView $view): Response
    {
        return Inertia::render('condominium/community/polls/show', ['poll' => $view->detail($poll->load('options'), $this->user($request))]);
    }

    public function edit(Poll $poll, DescribeActiveCondominium $condominium): Response
    {
        $timezone = $condominium->handle()['timezone'];

        return Inertia::render('condominium/community/polls/form', [
            'poll' => [
                'id' => $poll->id,
                'title' => $poll->title,
                'description' => $poll->description,
                'mode' => $poll->mode->value,
                'quorum_percent' => $poll->quorum_percent,
                // Hora de pared del condominio, para el campo datetime-local.
                'closes_at' => $poll->closes_at?->copy()->setTimezone($timezone)->format('Y-m-d\TH:i'),
                'options' => $poll->options->pluck('label')->all(),
                'meeting_id' => $poll->meeting_id,
            ],
            'modes' => PollMode::options(),
            'meetings' => $this->meetings(),
            'meeting_id' => $poll->meeting_id,
        ]);
    }

    public function update(PollRequest $request, Poll $poll, SavePoll $save): RedirectResponse
    {
        $save->handle($poll, $request->pollData(), $this->user($request)->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Borrador guardado.')]);

        return to_route('condominium.community.polls.show', $poll->id);
    }

    public function open(Request $request, Poll $poll, OpenPoll $open): RedirectResponse
    {
        $open->handle($poll, $this->user($request)->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Votación abierta. Les avisamos a los que votan.')]);

        return back(fallback: route('condominium.community.polls.show', $poll->id));
    }

    public function close(Poll $poll, ClosePoll $close): RedirectResponse
    {
        $close->handle($poll);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Votación cerrada. El resultado ya se ve.')]);

        return back(fallback: route('condominium.community.polls.show', $poll->id));
    }

    public function cancel(Poll $poll, CancelPoll $cancel): RedirectResponse
    {
        $cancel->handle($poll);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Votación cancelada.')]);

        return to_route('condominium.community.polls.index');
    }

    public function vote(VoteRequest $request, Poll $poll, CastVote $cast): RedirectResponse
    {
        $cast->handle($poll, $this->user($request)->id, $request->optionId(), $request->unitId());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Voto registrado. Es secreto: nadie ve qué votaste.')]);

        return back(fallback: route('condominium.community.polls.show', $poll->id));
    }

    /**
     * MT1: las reuniones a las que se puede atar una votación (en borrador o convocadas).
     *
     * @return list<array{id: int, title: string}>
     */
    private function meetings(): array
    {
        return array_values(Meeting::query()->whereIn('status', [MeetingStatus::Draft, MeetingStatus::Called])
            ->orderByDesc('starts_at')->orderByDesc('id')->limit(50)->get(['id', 'title'])
            ->map(fn (Meeting $meeting): array => ['id' => $meeting->id, 'title' => $meeting->title])->all());
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
