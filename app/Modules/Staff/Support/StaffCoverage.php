<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

/**
 * @internal PE4: la cobertura de hoy del condominio activo, para la vista de la administradora y los
 * avisos: cuántos turnos van cubiertos, cuántos por llegar y cuáles quedaron sin cubrir.
 */
final class StaffCoverage
{
    /**
     * @return array{shifts: int, covered: int, pending: int, uncovered: list<array<string, mixed>>}
     */
    public static function today(): array
    {
        $rows = AttendanceDay::build(StaffCalendar::today())['rows'];
        $uncovered = array_values(array_filter($rows, fn (array $row): bool => in_array($row['status'], ['absent', 'excused'], true)));

        return [
            'shifts' => count($rows),
            'covered' => count(array_filter($rows, fn (array $row): bool => in_array($row['status'], ['present', 'late'], true))),
            'pending' => count(array_filter($rows, fn (array $row): bool => $row['status'] === 'pending')),
            'uncovered' => $uncovered,
        ];
    }
}
