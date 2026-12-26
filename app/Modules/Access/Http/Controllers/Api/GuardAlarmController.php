<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\AttendAlarm;
use App\Modules\Access\Actions\CloseAlarm;
use App\Modules\Access\Http\Requests\CloseAlarmRequest;
use App\Modules\Access\Http\Resources\AlarmResource;
use App\Modules\Access\Models\Alarm;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * AL1 (ACC-18): las alarmas para portería y la administración.
 */
#[Group('Portería', weight: 5)]
final class GuardAlarmController extends Controller
{
    /**
     * Las alarmas abiertas (activas y en atención), de la más vieja a la más nueva.
     */
    public function index(): AnonymousResourceCollection
    {
        return AlarmResource::collection(Alarm::query()->open()->orderBy('id')->get());
    }

    /**
     * Tomar una alarma activa. Si ya la tomó otro, vuelve como estaba.
     */
    public function attend(Request $request, Alarm $alarm, AttendAlarm $attend): AlarmResource
    {
        return AlarmResource::make($attend->handle($alarm, (int) $request->user()?->getAuthIdentifier()));
    }

    /**
     * Cerrar una alarma abierta con lo que pasó.
     */
    public function close(CloseAlarmRequest $request, Alarm $alarm, CloseAlarm $close): AlarmResource
    {
        return AlarmResource::make($close->handle($alarm, (int) $request->user()?->getAuthIdentifier(), $request->resolution()));
    }
}
