<?php

declare(strict_types=1);

namespace App\Modules\Access\Database\Seeders;

use App\Models\User;
use App\Modules\Access\Enums\LostFoundKind;
use App\Modules\Access\Enums\LostFoundStatus;
use App\Modules\Access\Enums\LostFoundSubject;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * LF1 (ACC-19): avisos de ejemplo en cada condominio: un perro perdido de un residente, unas llaves
 * que encontró portería y un paraguas ya devuelto. Sin fotos ni avisos. Idempotente: si ya hay
 * avisos, no hace nada.
 */
final class LostFoundDemoSeeder extends Seeder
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

        $forEach->handle(function () use ($units, $owner, $guard): void {
            if (LostFoundPost::query()->exists()) {
                return;
            }

            $unit = $units->handle($owner)[0]['id'] ?? null;
            $now = CarbonImmutable::now();

            foreach ([
                [$owner, LostFoundKind::Lost, LostFoundSubject::Pet, 'Perra salchicha marrón, se llama Luna', 'Tiene collar rojo. Es mansa pero se asusta con los autos.', 'Jardín del bloque B', $unit, 1, null],
                [$guard, LostFoundKind::Found, LostFoundSubject::Object, 'Llaves con llavero azul', 'Tres llaves y un control de portón.', 'Estacionamiento de visitas', null, 0, null],
                [$guard, LostFoundKind::Found, LostFoundSubject::Object, 'Paraguas negro', null, 'Ascensor del bloque A', null, 4, 'Lo retiró su dueño en portería.'],
            ] as [$userId, $kind, $subject, $title, $description, $place, $unitId, $daysAgo, $resolution]) {
                $at = $now->subDays($daysAgo)->subHours(2);
                $post = new LostFoundPost([
                    'user_id' => $userId, 'kind' => $kind, 'subject' => $subject, 'title' => $title,
                    'description' => $description, 'place' => $place, 'unit_id' => $unitId, 'show_unit' => $unitId !== null,
                ]);
                $post->forceFill([
                    'status' => $resolution === null ? LostFoundStatus::Open : LostFoundStatus::Resolved,
                    'resolved_at' => $resolution === null ? null : $at->addDay(),
                    'resolved_by' => $resolution === null ? null : $guard,
                    'resolution' => $resolution,
                    'created_at' => $at, 'updated_at' => $at,
                ])->save();
            }
        });
    }
}
