<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\AlarmType;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Support\AlarmNotices;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * AL1 (ACC-18): un residente activa la alarma y se avisa a portería y a la administración.
 *
 * - Idempotente por `client_uuid`: el mismo envío repetido devuelve la misma alarma.
 * - Una abierta por persona: si ya tiene una activa o en atención, se devuelve esa y no se avisa de
 *   nuevo (dos toques no son dos emergencias).
 * - La vivienda tiene que ser una de las suyas. Sin elegir, va la única que tiene; si tiene varias,
 *   tiene que elegir. Quien no vive en ninguna (un administrador, por ejemplo) la activa sin vivienda.
 */
final class RaiseAlarm
{
    public function __construct(
        private readonly ListResidentUnits $units,
        private readonly AlarmNotices $notices,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array{type: AlarmType, note?: string|null, unit_id?: int|null, client_uuid?: string|null}  $data
     */
    public function handle(int $userId, array $data): Alarm
    {
        $uuid = $data['client_uuid'] ?? null;
        $mine = array_column($this->units->handle($userId), 'id');
        $unitId = $data['unit_id'] ?? (count($mine) === 1 ? $mine[0] : null);

        if ($unitId === null && count($mine) > 1) {
            throw ValidationException::withMessages(['unit_id' => __('Elegí la vivienda.')]);
        }

        if ($unitId !== null && ! in_array($unitId, $mine, true)) {
            throw ValidationException::withMessages(['unit_id' => __('Esa vivienda no es tuya.')]);
        }

        return DB::transaction(function () use ($userId, $data, $uuid, $unitId): Alarm {
            $existing = Alarm::query()->where('user_id', $userId)
                ->where(fn ($query) => $query->open()->when($uuid !== null, fn ($query) => $query->orWhere('client_uuid', $uuid)))
                ->lockForUpdate()->orderByDesc('id')->first();

            if ($existing !== null) {
                return $existing;
            }

            $alarm = Alarm::query()->create([
                'user_id' => $userId,
                'unit_id' => $unitId,
                'type' => $data['type'],
                'note' => ($data['note'] ?? null) ?: null,
                'client_uuid' => $uuid,
            ]);

            $this->tenant->afterCommit(fn () => $this->notices->raised($alarm->load('user')));

            return $alarm;
        });
    }
}
