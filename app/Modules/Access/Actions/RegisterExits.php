<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * K3 (ACC-03): registra la salida de una o varias visitas con la hora del servidor. Una visita que
 * ya salió se deja como está (una salida repetida se ignora), así un doble toque o dos guardias a
 * la vez no pisan la hora.
 *
 * Los ids llegan validados como visitas del condominio activo.
 */
final class RegisterExits
{
    /**
     * @param  list<int>  $visitIds
     * @return int cuántas salidas se registraron
     */
    public function handle(array $visitIds, ?int $exitedBy): int
    {
        if ($visitIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($visitIds, $exitedBy): int {
            $now = now();
            $visits = Visit::query()->whereKey($visitIds)->inside()->orderBy('id')->lockForUpdate()->get();

            foreach ($visits as $visit) {
                // Uno por uno, para que la auditoría guarde cada salida.
                $visit->update(['exited_at' => $now->max($visit->entered_at), 'exited_by' => $exitedBy]);
            }

            return $visits->count();
        });
    }
}
