<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\RecordRoundScans;
use App\Modules\Access\Http\Requests\RoundScansRequest;
use App\Modules\Access\Support\RoundBoard;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Illuminate\Http\JsonResponse;

/**
 * RD1 (ACC-17): las rondas del guardia (04-api-movil.md), en la app y en la pantalla web (que manda
 * lo que juntó sin conexión). Idempotente por client_uuid.
 */
final class RoundScanController extends Controller
{
    /** Los puntos activos (con su token, para reconocerlos sin conexión) y las vueltas en curso. */
    public function show(DescribeActiveCondominium $condominium): JsonResponse
    {
        return response()->json(RoundBoard::desk($condominium->handle()['timezone']));
    }

    /** Cada pasada vuelve con recorded, duplicate (ya estaba) o unknown (el QR no es de un punto activo). */
    public function store(RoundScansRequest $request, RecordRoundScans $record): JsonResponse
    {
        return response()->json(['scans' => $record->handle($request->scans(), $request->user()?->getAuthIdentifier() === null ? null : (int) $request->user()->getAuthIdentifier())]);
    }
}
