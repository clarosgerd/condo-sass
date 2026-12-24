<?php

declare(strict_types=1);

namespace App\Modules\Staff\Listings;

use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use Carbon\CarbonImmutable;

/**
 * PE4 (PER-08): la asistencia del personal de la administradora en todos sus condominios, con los
 * mismos números que la pantalla: el total de cada condominio y cada persona en cada condominio,
 * con sus horas, para repartir el costo.
 */
final class OrganizationAttendanceList implements Exportable
{
    /**
     * @param  list<array{name: string, totals: array<string, int>}>  $condominiums
     * @param  list<array<string, mixed>>  $people  con `condominium` y `name`
     */
    public function __construct(
        private readonly string $organization,
        private readonly CarbonImmutable $from,
        private readonly CarbonImmutable $to,
        private readonly array $condominiums,
        private readonly array $people,
    ) {}

    public function exportTitle(): string
    {
        return (string) __('Asistencia del personal de :name', ['name' => $this->organization]);
    }

    public function exportFilters(): array
    {
        return [AttendanceColumns::period($this->from, $this->to)];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Sección')),
            new ExportColumn(__('Condominio')),
            new ExportColumn(__('Persona')),
            ...AttendanceColumns::columns(),
        ];
    }

    public function exportCount(): int
    {
        return count($this->condominiums) + count($this->people);
    }

    public function exportRows(): iterable
    {
        foreach ($this->condominiums as $condominium) {
            yield [(string) __('Por condominio'), $condominium['name'], null, ...AttendanceColumns::values($condominium['totals'])];
        }

        foreach ($this->people as $person) {
            yield [(string) __('Por persona'), (string) $person['condominium'], (string) $person['name'], ...AttendanceColumns::values($person)];
        }
    }
}
