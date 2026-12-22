<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\SyncVisits;
use App\Modules\Access\Http\Requests\SyncVisitsRequest;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

/**
 * Z1 (ACC-14): el lote de portería sin conexión. Lo usan la app (API v1) y la portería web
 * (`condominio/porteria/sincronizar`), con la misma Action.
 */
#[Group('Portería', weight: 5)]
final class VisitSyncController extends Controller
{
    /**
     * Sincronizar ingresos y salidas registrados sin conexión (hasta 200 de cada uno).
     *
     * Primero los ingresos y después las salidas, que se buscan por el `client_uuid` del ingreso.
     * Cada ítem trae su `status`: ingresos `created`, `duplicate` o `rejected`; salidas `exited`,
     * `duplicate` o `rejected`. Un rechazado trae `errors` y no se vuelve a aceptar igual: hay que
     * avisarle al guardia. `warnings` avisa de una persona restringida, una visita fuera de horario o
     * una invitación que ya no dejaba entrar (el ingreso se guardó igual, como visita común).
     *
     * `entered_at` y `exited_at` son la hora del teléfono, en ISO 8601 con zona; no puede ser futura
     * ni de hace más de 72 horas. Repetir el lote es seguro.
     */
    public function store(SyncVisitsRequest $request, SyncVisits $sync): JsonResponse
    {
        return response()->json($sync->handle($request->visits(), $request->exits(), $request->user()?->id));
    }
}
