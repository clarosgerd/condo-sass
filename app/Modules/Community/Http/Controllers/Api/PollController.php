<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Community\Actions\CastVote;
use App\Modules\Community\Http\Requests\VoteRequest;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Support\PollView;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * VT1 (COM-03): votar desde la app. Se arman y abren desde la web.
 */
#[Group('Votaciones', weight: 3)]
final class PollController extends Controller
{
    /**
     * Las votaciones abiertas y cerradas. `pending` dice si al usuario le queda votar.
     */
    public function index(Request $request, PollView $view): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(['data' => array_values(PollView::query($user)->get()->map(fn (Poll $poll): array => $view->summary($poll, $user))->all())]);
    }

    /**
     * Una votación: opciones, por qué viviendas puede votar el usuario (`mine`) y, cerrada, el
     * resultado con participación y quórum.
     */
    public function show(Request $request, Poll $poll, PollView $view): JsonResponse
    {
        return response()->json(['data' => $view->detail($poll->load('options'), $this->user($request))]);
    }

    /**
     * Votar. Por vivienda, `unit_id` hace falta si el usuario es propietario de más de una. El voto
     * es secreto y no se cambia.
     */
    public function vote(VoteRequest $request, Poll $poll, CastVote $cast, PollView $view): JsonResponse
    {
        $user = $this->user($request);
        $cast->handle($poll, $user->id, $request->optionId(), $request->unitId());

        return response()->json(['data' => $view->detail($poll->load('options'), $user)], 201);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
