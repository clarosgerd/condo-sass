<?php

declare(strict_types=1);

namespace App\Modules\Community\Database\Seeders;

use App\Models\User;
use App\Modules\Community\Actions\CastVote;
use App\Modules\Community\Actions\ClosePoll;
use App\Modules\Community\Actions\SavePoll;
use App\Modules\Community\Enums\PollMode;
use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Support\PollElectorate;
use App\Modules\Tenancy\Actions\ListPollElectorate;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * VT1 (COM-03): votaciones de ejemplo en cada condominio: una abierta por vivienda (con algunas
 * viviendas que ya votaron, no la del propietario de la demo), una cerrada por alícuota con su
 * resultado y una encuesta abierta por persona. Se abren sin avisar. Idempotente: si ya hay alguna,
 * no hace nada.
 */
final class PollsDemoSeeder extends Seeder
{
    public function run(
        RunForEachCondominium $forEach,
        SavePoll $save,
        CastVote $cast,
        ClosePoll $close,
        PollElectorate $electorate,
        ListPollElectorate $units,
    ): void {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $admin = User::query()->where('email', 'admin@demo.test')->value('id');
        $owner = User::query()->where('email', 'propietario@demo.test')->value('id');

        if (! is_int($admin)) {
            return;
        }

        $forEach->handle(function () use ($save, $cast, $close, $electorate, $units, $admin, $owner): void {
            if (Poll::query()->exists() || $units->handle() === []) {
                return;
            }

            $open = function (Poll $poll) use ($electorate, $admin): Poll {
                $size = $electorate->size($poll->mode);
                $poll->forceFill([
                    'status' => PollStatus::Open,
                    'opened_at' => now(),
                    'opened_by' => $admin,
                    'eligible_count' => $size['count'],
                    'eligible_weight' => $size['weight'],
                ])->save();

                return $poll->load('options');
            };

            $vote = function (Poll $poll, int $every, ?int $skip) use ($cast, $units): void {
                $options = $poll->options->pluck('id')->all();

                foreach ($units->handle() as $position => $unit) {
                    $voter = $unit['owners'][0] ?? null;

                    if ($voter === null || $voter === $skip || $position % $every === $every - 1) {
                        continue;
                    }

                    $cast->handle($poll, $voter, $options[$position % 3 === 2 ? 1 : 0], $unit['id']);
                }
            };

            $closed = $open($save->handle(null, [
                'title' => '¿Aprobamos el cambio de la bomba de agua?',
                'description' => 'Presupuesto de Bs 18.500, con instalación. Se paga del fondo de reserva.',
                'mode' => PollMode::Aliquot,
                'quorum_percent' => 50,
                'closes_at' => CarbonImmutable::now()->addDays(2),
                'options' => ['Sí', 'No', 'Me abstengo'],
            ], $admin));
            $vote($closed, 4, null);
            $close->handle($closed);
            $closed->forceFill([
                'opened_at' => now()->subDays(12),
                'closes_at' => now()->subDays(5),
                'closed_at' => now()->subDays(5),
            ])->save();

            $byUnit = $open($save->handle(null, [
                'title' => '¿Pintamos la fachada en marzo?',
                'description' => 'Dos presupuestos: Bs 42.000 (pintura lavable) y Bs 35.000 (pintura común). Se cobra en tres cuotas.',
                'mode' => PollMode::Units,
                'quorum_percent' => 50,
                'closes_at' => CarbonImmutable::now()->addDays(6)->startOfHour(),
                'options' => ['Sí, con pintura lavable', 'Sí, con pintura común', 'No por ahora'],
            ], $admin));
            $vote($byUnit, 2, is_int($owner) ? $owner : null);

            $open($save->handle(null, [
                'title' => '¿Qué horario preferís para la piscina en verano?',
                'description' => 'Es una encuesta: la decisión la toma el directorio.',
                'mode' => PollMode::People,
                'quorum_percent' => null,
                'closes_at' => CarbonImmutable::now()->addDays(10)->startOfHour(),
                'options' => ['De 8 a 20', 'De 10 a 22', 'Me da igual'],
            ], $admin));
        });
    }
}
