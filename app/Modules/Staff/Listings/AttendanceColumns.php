<?php

declare(strict_types=1);

namespace App\Modules\Staff\Listings;

use App\Shared\Export\ColumnType;
use App\Shared\Export\ExportColumn;
use Carbon\CarbonImmutable;

/**
 * @internal PE4 (PER-08): las columnas de conteo de la asistencia, las mismas en el reporte del
 * condominio y en el de la administradora. La tardanza y las horas van en minutos (el exportador las
 * escribe en horas).
 */
final class AttendanceColumns
{
    private const array KEYS = ['shifts', 'covered', 'present', 'late', 'absent', 'excused', 'early', 'late_minutes', 'worked_minutes'];

    /** @return list<ExportColumn> */
    public static function columns(): array
    {
        return [
            new ExportColumn(__('Turnos'), ColumnType::Integer),
            new ExportColumn(__('Cubiertos'), ColumnType::Integer),
            new ExportColumn(__('Presentes'), ColumnType::Integer),
            new ExportColumn(__('Con tardanza'), ColumnType::Integer),
            new ExportColumn(__('Ausencias'), ColumnType::Integer),
            new ExportColumn(__('Justificadas'), ColumnType::Integer),
            new ExportColumn(__('Salidas antes'), ColumnType::Integer),
            new ExportColumn(__('Tardanza (horas)'), ColumnType::Hours),
            new ExportColumn(__('Horas trabajadas'), ColumnType::Hours),
        ];
    }

    /**
     * @param  array<string, mixed>  $counts
     * @return list<int|null>
     */
    public static function values(array $counts): array
    {
        return array_map(fn (string $key): ?int => isset($counts[$key]) ? (int) $counts[$key] : null, self::KEYS);
    }

    public static function period(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return (string) __('Del :from al :to', ['from' => $from->format('d/m/Y'), 'to' => $to->format('d/m/Y')]);
    }
}
