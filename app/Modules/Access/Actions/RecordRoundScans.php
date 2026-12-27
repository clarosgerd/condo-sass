<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\RoundScan;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * RD1 (ACC-17): anota las pasadas de un guardia por los puntos, en un lote (las de sin conexión llegan
 * juntas). Idempotente por client_uuid. La hora del teléfono vale si es de las últimas 24 horas y no
 * del futuro (con 5 minutos de margen); si no, la del servidor.
 */
final class RecordRoundScans
{
    public const int MAX_ITEMS = 100;

    /**
     * @param  list<array{client_uuid: string, token: string, scanned_at?: string|null, latitude?: float|null, longitude?: float|null, accuracy?: int|float|null}>  $items
     * @return list<array{client_uuid: string, status: 'recorded'|'duplicate'|'unknown', checkpoint: string|null}>
     */
    public function handle(array $items, ?int $userId): array
    {
        $tokens = array_values(array_unique(array_map(fn (array $item): string => RoundCheckpoint::tokenFrom($item['token']), $items)));
        $checkpoints = RoundCheckpoint::query()->whereIn('token', $tokens)->where('is_active', true)->get()->keyBy('token');
        $results = [];

        foreach ($items as $item) {
            $checkpoint = $checkpoints[RoundCheckpoint::tokenFrom($item['token'])] ?? null;

            if ($checkpoint === null) {
                $results[] = ['client_uuid' => $item['client_uuid'], 'status' => 'unknown', 'checkpoint' => null];

                continue;
            }

            $results[] = [
                'client_uuid' => $item['client_uuid'],
                'status' => $this->record($checkpoint, $item, $userId) ? 'recorded' : 'duplicate',
                'checkpoint' => $checkpoint->name,
            ];
        }

        return $results;
    }

    /**
     * @param  array{client_uuid: string, token: string, scanned_at?: string|null, latitude?: float|null, longitude?: float|null, accuracy?: int|float|null}  $item
     */
    private function record(RoundCheckpoint $checkpoint, array $item, ?int $userId): bool
    {
        if (RoundScan::query()->withoutGlobalScopes()->where('client_uuid', $item['client_uuid'])->exists()) {
            return false;
        }

        $device = self::deviceTime($item['scanned_at'] ?? null);
        $hasGps = isset($item['latitude'], $item['longitude']);

        try {
            DB::transaction(fn () => RoundScan::query()->create([
                'checkpoint_id' => $checkpoint->id,
                'scanned_by' => $userId,
                'client_uuid' => $item['client_uuid'],
                'scanned_at' => $device ?? now(),
                'device_scanned_at' => $device,
                'latitude' => $hasGps ? round((float) $item['latitude'], 6) : null,
                'longitude' => $hasGps ? round((float) $item['longitude'], 6) : null,
                'accuracy_m' => $hasGps && isset($item['accuracy']) ? (int) round((float) $item['accuracy']) : null,
            ]));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private static function deviceTime(?string $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $at = CarbonImmutable::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }

        return $at->betweenIncluded(now()->subDay(), now()->addMinutes(5)) ? $at : null;
    }
}
