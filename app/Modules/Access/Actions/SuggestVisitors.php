<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * L2 (ACC-05): visitantes anteriores cuyo CI empieza con lo que va escribiendo el guardia. De
 * cada CI sale su última visita (nombre, placa, tipo y vivienda), con la coincidencia exacta
 * primero y después las más recientes. Solo busca en el condominio activo (scope del modelo).
 */
final class SuggestVisitors
{
    public const int MIN_LENGTH = 3;

    public const int LIMIT = 5;

    /**
     * @return list<array{document: string, name: string|null, plate: string|null, type: string, unit_id: int|null, last_at: string}>
     */
    public function handle(string $document): array
    {
        if (mb_strlen($document) < self::MIN_LENGTH) {
            return [];
        }

        // La última visita de cada CI (DISTINCT ON se queda con la primera de cada grupo).
        $latest = Visit::query()
            ->selectRaw('DISTINCT ON (document) document, name, plate, type, unit_id, entered_at')
            ->where('document', 'like', addcslashes($document, '\\%_').'%')
            ->orderBy('document')->orderByDesc('entered_at')->orderByDesc('id');

        $rows = DB::query()->fromSub($latest, 'latest')
            ->orderByRaw('document = ? DESC', [$document])
            ->orderByDesc('entered_at')
            ->limit(self::LIMIT)
            ->get();

        return array_values($rows->map(fn (object $row) => [
            'document' => (string) $row->document,
            'name' => $row->name === null ? null : (string) $row->name,
            'plate' => $row->plate === null ? null : (string) $row->plate,
            'type' => (string) $row->type,
            'unit_id' => $row->unit_id === null ? null : (int) $row->unit_id,
            'last_at' => CarbonImmutable::parse((string) $row->entered_at, 'UTC')->toIso8601String(),
        ])->all());
    }
}
