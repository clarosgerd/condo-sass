<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Community\Actions\JoinMeeting;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Support\MeetingView;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MT1 (COM-04): las reuniones en la app. Se convocan y se cierran desde la web.
 */
#[Group('Reuniones', weight: 4)]
final class MeetingController extends Controller
{
    /**
     * Las reuniones convocadas y las que tienen acta. `invited` dice si al usuario lo convocan y
     * `joinable` si ahora puede entrar.
     */
    public function index(Request $request, MeetingView $view): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(['data' => array_values(MeetingView::query($user)->get()->map(fn (Meeting $meeting): array => $view->summary($meeting, $user))->all())]);
    }

    /**
     * Una reunión: orden del día, asistencia y quórum, votaciones y, cerrada, el acta (`document_id`
     * para bajarla desde Documentos). El link de la sala no viene: se pide con `join`.
     */
    public function show(Request $request, Meeting $meeting, MeetingView $view): JsonResponse
    {
        return response()->json(['data' => $view->detail($meeting, $this->user($request))]);
    }

    /**
     * Entrar: registra la asistencia (por las viviendas del propietario, o por la persona) y devuelve
     * el link de la sala para abrirlo. Se puede desde media hora antes del inicio.
     */
    public function join(Request $request, Meeting $meeting, JoinMeeting $join): JsonResponse
    {
        return response()->json(['data' => ['link' => $join->handle($meeting, $this->user($request)->id)]]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
