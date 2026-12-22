<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\RegisterExits;
use App\Modules\Access\Actions\RegisterVisit;
use App\Modules\Access\Http\Requests\ExitsRequest;
use App\Modules\Access\Http\Requests\VisitRequest;
use App\Modules\Access\Http\Resources\VisitResource;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Support\VisitNotices;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * M3 (ACC-02, ACC-03, ACC-04): ingresos y salidas desde la app del guardia. Usa las mismas Actions
 * y validaciones que la pantalla de portería.
 */
#[Group('Portería', weight: 5)]
final class GuardVisitController extends Controller
{
    /**
     * Registrar un ingreso. Va el CI o el nombre; la hora la pone el servidor.
     *
     * Idempotente por `client_uuid`: si se repite, devuelve la visita que ya existe con 200 en vez
     * de 201. Si el CI está restringido se registra igual y `restriction` trae el motivo.
     *
     * Con `invitation` (lo que leyó la cámara o el código) completa lo que falte, va a la unidad de quien
     * invitó y gasta un uso. Si la invitación no deja entrar, 422 y no se registra.
     *
     * Si el CI es de una visita frecuente de esa unidad, `frequent` es true; `off_schedule` avisa que vino
     * fuera de su día u horario. Se registra igual.
     */
    public function store(VisitRequest $request, RegisterVisit $register, VisitNotices $notices): JsonResponse
    {
        $result = $register->handle($request->visitData(), $request->user()?->id);

        if ($result['created']) {
            $notices->entered($result['visit']);
        }

        return VisitResource::make($result['visit']->load('restriction'))->response()
            ->setStatusCode($result['created'] ? 201 : 200);
    }

    /**
     * Registrar la salida de una visita. Si ya había salido, la devuelve con su hora original.
     */
    public function exit(Request $request, Visit $visit, RegisterExits $register): VisitResource
    {
        $register->handle([$visit->id], $request->user()?->id);

        return VisitResource::make($visit->refresh()->load('restriction'));
    }

    /**
     * Registrar varias salidas juntas (hasta 200). Las que ya habían salido quedan como estaban.
     */
    public function exitBatch(ExitsRequest $request, RegisterExits $register): AnonymousResourceCollection
    {
        $ids = $request->visitIds();
        $register->handle($ids, $request->user()?->id);

        return VisitResource::collection(Visit::query()->with('restriction')->whereKey($ids)->orderBy('id')->get());
    }
}
