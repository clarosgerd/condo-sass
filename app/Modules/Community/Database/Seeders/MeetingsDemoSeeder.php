<?php

declare(strict_types=1);

namespace App\Modules\Community\Database\Seeders;

use App\Models\User;
use App\Modules\Community\Actions\CloseMeeting;
use App\Modules\Community\Actions\SaveMeeting;
use App\Modules\Community\Enums\MeetingAudience;
use App\Modules\Community\Enums\MeetingModality;
use App\Modules\Community\Enums\MeetingQuorumBasis;
use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MeetingAttendance;
use App\Modules\Community\Support\MeetingRoster;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * MT1 (COM-04): reuniones de ejemplo en cada condominio: una asamblea pasada con su acta (la
 * asistencia de casi todas las viviendas, una con poder) y una asamblea virtual convocada para la
 * semana que viene. Sin avisos. Idempotente: si ya hay alguna, no hace nada.
 */
final class MeetingsDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, SaveMeeting $save, CloseMeeting $close, MeetingRoster $roster): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $admin = User::query()->where('email', 'admin@demo.test')->value('id');

        if (! is_int($admin)) {
            return;
        }

        $forEach->handle(function () use ($save, $close, $roster, $admin): void {
            if (Meeting::query()->exists() || $roster->unitsForRoster() === []) {
                return;
            }

            $call = function (Meeting $meeting) use ($roster, $admin): Meeting {
                $size = $roster->size($meeting->audience);
                $meeting->forceFill([
                    'status' => MeetingStatus::Called,
                    'called_at' => now(),
                    'called_by' => $admin,
                    'eligible_count' => $size['count'],
                    'eligible_weight' => $size['weight'],
                ])->save();

                return $meeting;
            };

            $past = $call($save->handle(null, [
                'title' => 'Asamblea ordinaria de diciembre',
                'agenda' => "Informe de la administración\nCambio de la bomba de agua\nVarios",
                'audience' => MeetingAudience::Owners,
                'modality' => MeetingModality::Hybrid,
                'starts_at' => CarbonImmutable::now()->subDays(5)->setTime(19, 0),
                'duration_minutes' => 90,
                'location' => 'Salón de eventos, planta baja',
                'link' => 'https://meet.jit.si/condominio-demo-asamblea',
                'quorum_basis' => MeetingQuorumBasis::Aliquot,
                'quorum_percent' => 50,
            ], $admin));

            foreach ($roster->unitsForRoster() as $position => $unit) {
                if ($position % 4 === 3) {
                    continue;
                }

                MeetingAttendance::query()->create([
                    'meeting_id' => $past->id,
                    'unit_id' => $unit['id'],
                    'source' => $position % 2 === 0 ? MeetingAttendance::JOINED : MeetingAttendance::MANUAL,
                    'proxy' => $position === 1 ? 'Familiar con poder' : null,
                    'marked_by' => $admin,
                ]);
            }

            $close->handle($past, "1. Informe de la administración: se presentó la rendición de noviembre, sin observaciones.\n2. Bomba de agua: se aprueba cambiarla con el fondo de reserva.\n3. Varios: se pide revisar la iluminación del estacionamiento.", $admin, notify: false);

            $call($save->handle(null, [
                'title' => 'Asamblea extraordinaria: fachada',
                'agenda' => "Presupuestos para pintar la fachada\nForma de pago",
                'audience' => MeetingAudience::Owners,
                'modality' => MeetingModality::Virtual,
                'starts_at' => CarbonImmutable::now()->addDays(7)->setTime(19, 30),
                'duration_minutes' => 60,
                'location' => null,
                'link' => 'https://meet.jit.si/condominio-demo-fachada',
                'quorum_basis' => MeetingQuorumBasis::Units,
                'quorum_percent' => 50,
            ], $admin));
        });
    }
}
