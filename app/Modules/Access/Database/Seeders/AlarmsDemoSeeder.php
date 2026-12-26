<?php

declare(strict_types=1);

namespace App\Modules\Access\Database\Seeders;

use App\Models\User;
use App\Modules\Access\Enums\AlarmStatus;
use App\Modules\Access\Enums\AlarmType;
use App\Modules\Access\Models\Alarm;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Condominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * AL1 (ACC-18): una alarma ya cerrada en cada condominio, para que el historial no arranque vacío.
 * No deja ninguna abierta: el aviso en pantalla quedaría prendido en toda la demo. Sin avisos.
 * Idempotente: si ya hay alarmas, no hace nada.
 */
final class AlarmsDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, ListResidentUnits $units): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $owner = User::query()->where('email', 'propietario@demo.test')->value('id');
        $guard = User::query()->where('email', 'guardia@demo.test')->value('id');

        if (! is_int($owner) || ! is_int($guard)) {
            return;
        }

        $forEach->handle(function (Condominium $condominium) use ($units, $owner, $guard): void {
            $unit = $units->handle($owner)[0]['id'] ?? null;

            if ($unit === null || Alarm::query()->exists()) {
                return;
            }

            $at = CarbonImmutable::today($condominium->timezone)->subDays(3)->setTime(21, 15)->utc();
            $alarm = new Alarm(['user_id' => $owner, 'unit_id' => $unit, 'type' => AlarmType::Security, 'note' => 'Alguien intenta abrir la puerta del bloque.']);
            $alarm->forceFill([
                'status' => AlarmStatus::Closed,
                'attended_at' => $at->addMinutes(2), 'attended_by' => $guard,
                'closed_at' => $at->addMinutes(20), 'closed_by' => $guard,
                'resolution' => 'Era un vecino que se olvidó las llaves; se lo acompañó hasta su departamento.',
                'created_at' => $at, 'updated_at' => $at->addMinutes(20),
            ])->save();
        });
    }
}
