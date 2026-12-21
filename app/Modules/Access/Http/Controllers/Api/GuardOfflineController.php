<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\BuildOfflinePackage;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

/**
 * Z2 (ACC-14, ACC-15): el paquete para trabajar sin conexión. Lo usan la app (API v1) y la portería
 * web (`condominio/porteria/paquete`), con la misma Action.
 */
#[Group('Portería', weight: 5)]
final class GuardOfflineController extends Controller
{
    /**
     * Todo lo necesario para registrar sin conexión, en un solo pedido: puntos, viviendas, tipos,
     * restringidos, visitas frecuentes con su horario, invitaciones del día (con `token_hash`) y
     * quienes están adentro (con su `client_uuid`, para registrarles la salida).
     *
     * Bajarlo con señal cada pocos minutos. Pasado `expires_at` (el fin del día del condominio) las
     * invitaciones ya no son las de hoy. Lleva CI: el teléfono lo borra al cerrar sesión. No se guarda
     * en cachés intermedias.
     */
    public function show(BuildOfflinePackage $package): JsonResponse
    {
        return response()->json(['data' => $package->handle()])
            ->header('Cache-Control', 'no-store, private');
    }
}
