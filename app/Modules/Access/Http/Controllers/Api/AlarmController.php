<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\CancelAlarm;
use App\Modules\Access\Actions\RaiseAlarm;
use App\Modules\Access\Http\Controllers\AlarmController as WebAlarmController;
use App\Modules\Access\Http\Requests\RaiseAlarmRequest;
use App\Modules\Access\Http\Resources\AlarmResource;
use App\Modules\Access\Models\Alarm;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * AL1 (ACC-18): la alarma del residente desde la app.
 */
#[Group('Alarma', weight: 4)]
final class AlarmController extends Controller
{
    /**
     * Mis últimas alarmas (hasta 10), de la más nueva a la más vieja.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return AlarmResource::collection(Alarm::query()->where('user_id', $request->user()?->getAuthIdentifier())
            ->orderByDesc('id')->limit(WebAlarmController::RECENT)->get());
    }

    /**
     * Activar la alarma. Avisa a portería y a la administración.
     *
     * Mandá un `client_uuid` nuevo por cada toque: si el envío se repite, vuelve la misma alarma
     * (200). Si ya tenés una abierta, vuelve esa (200) y no se avisa de nuevo. Una nueva responde 201.
     * Con varias viviendas, `unit_id` es obligatorio.
     */
    public function store(RaiseAlarmRequest $request, RaiseAlarm $raise): JsonResponse
    {
        $alarm = $raise->handle((int) $request->user()?->getAuthIdentifier(), $request->alarmData());

        return AlarmResource::make($alarm)->response()->setStatusCode($alarm->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Avisar que fue sin querer, mientras siga abierta. Portería y la administración se enteran.
     */
    public function cancel(Alarm $alarm, CancelAlarm $cancel): AlarmResource
    {
        return AlarmResource::make($cancel->handle($alarm));
    }
}
