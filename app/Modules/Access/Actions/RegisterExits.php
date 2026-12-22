<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\Visit;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * K3 (ACC-03): registra la salida de una o varias visitas con la hora del servidor. Una visita que
 * ya salió se deja como está (una salida repetida se ignora), así un doble toque o dos guardias a
 * la vez no pisan la hora.
 *
 * Z1 (ACC-14): con `$at`, la hora del teléfono (salida sin conexión), que queda también en
 * device_exited_at. Nunca antes del ingreso.
 *
 * Los ids llegan validados como visitas del condominio activo.
 */
final class RegisterExits
{
    /**
     * @param  list<int>  $visitIds
     * @return int cuántas salidas se registraron
     */
    public function handle(array $visitIds, ?int $exitedBy, ?CarbonInterface $at = null): int
    {
        if ($visitIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($visitIds, $exitedBy, $at): int {
            $now = $at ?? now();
            $visits = Visit::query()->whereKey($visitIds)->inside()->orderBy('id')->lockForUpdate()->get();

            foreach ($visits as $visit) {
                // Uno por uno, para que la auditoría guarde cada salida.
                $visit->update([
                    'exited_at' => $now->max($visit->entered_at),
                    'device_exited_at' => $at,
                    'exited_by' => $exitedBy,
                ]);
            }

            return $visits->count();
        });
    }
}
