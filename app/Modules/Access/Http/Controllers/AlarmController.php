<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\CancelAlarm;
use App\Modules\Access\Actions\RaiseAlarm;
use App\Modules\Access\Enums\AlarmType;
use App\Modules\Access\Http\Requests\RaiseAlarmRequest;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Support\AlarmView;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * AL1 (ACC-18): la alarma del residente. Elige qué pasa, confirma, y ve si portería la tomó. La
 * autorización va en cada ruta (`can:`).
 */
final class AlarmController extends Controller
{
    public const int RECENT = 10;

    public function index(Request $request, ListResidentUnits $units, AlarmView $view): Response
    {
        $userId = (int) $request->user()?->id;
        $mine = Alarm::query()->where('user_id', $userId)->with(AlarmView::WITH)->orderByDesc('id')->limit(self::RECENT)->get();

        return Inertia::render('condominium/alarm/index', [
            'types' => AlarmType::options(),
            'units' => array_map(fn (array $unit): array => ['value' => (string) $unit['id'], 'label' => $unit['code']], $units->handle($userId)),
            'alarms' => $view->many($mine, withUser: false),
            'note_max' => RaiseAlarmRequest::NOTE_MAX,
        ]);
    }

    public function store(RaiseAlarmRequest $request, RaiseAlarm $raise): RedirectResponse
    {
        $alarm = $raise->handle((int) $request->user()?->id, $request->alarmData());

        Inertia::flash('toast', $alarm->wasRecentlyCreated
            ? ['type' => 'success', 'message' => __('Alarma enviada. Portería y la administración ya tienen el aviso.')]
            : ['type' => 'info', 'message' => __('Ya tenés una alarma abierta: portería la tiene.')]);

        return to_route('condominium.alarm.index');
    }

    public function cancel(Alarm $alarm, CancelAlarm $cancel): RedirectResponse
    {
        $cancel->handle($alarm);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Avisamos que fue sin querer.')]);

        return to_route('condominium.alarm.index');
    }
}
