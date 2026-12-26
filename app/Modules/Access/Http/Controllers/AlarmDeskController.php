<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\AttendAlarm;
use App\Modules\Access\Actions\CloseAlarm;
use App\Modules\Access\Enums\AlarmStatus;
use App\Modules\Access\Http\Requests\CloseAlarmRequest;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Support\AlarmView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * AL1 (ACC-18): las alarmas para portería y la administración: las abiertas arriba, para tomarlas y
 * cerrarlas, y el historial. El directorio solo mira. `open` es lo que consulta el aviso en pantalla.
 */
final class AlarmDeskController extends Controller
{
    public function index(AlarmView $view): Response
    {
        $open = Alarm::query()->open()->with(AlarmView::WITH)->orderBy('id')->get();
        $history = Alarm::query()->whereNotIn('id', $open->modelKeys())->with(AlarmView::WITH)->orderByDesc('id')->paginate(20);

        return Inertia::render('condominium/access/alarms/index', [
            'open' => $view->many($open, withUser: true),
            'history' => $history->setCollection(collect($view->many($history->getCollection(), withUser: true))),
            'can' => ['respond' => Gate::allows('respond', Alarm::class)],
        ]);
    }

    /** Para el aviso en pantalla: cuántas abiertas hay y la última. */
    public function open(Request $request, AlarmView $view): JsonResponse
    {
        $open = Alarm::query()->open()->with(AlarmView::WITH)->orderByDesc('id')->get();

        return response()->json([
            'count' => $open->count(),
            'active' => $open->filter(fn (Alarm $alarm): bool => $alarm->status === AlarmStatus::Active)->count(),
            'latest' => $open->isEmpty() ? null : $view->one($open->first(), withUser: true),
        ]);
    }

    public function attend(Request $request, Alarm $alarm, AttendAlarm $attend): RedirectResponse
    {
        $attend->handle($alarm, (int) $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('La tomaste. Quien la activó ya sabe que va alguien.')]);

        return back(fallback: route('condominium.access.alarms.index'));
    }

    public function close(CloseAlarmRequest $request, Alarm $alarm, CloseAlarm $close): RedirectResponse
    {
        $close->handle($alarm, (int) $request->user()?->id, $request->resolution());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Alarma cerrada.')]);

        return back(fallback: route('condominium.access.alarms.index'));
    }
}
