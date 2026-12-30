<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Listings;

use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use Carbon\CarbonImmutable;

/**
 * PL3: el tablero de la plataforma en Excel, una fila por condominio (las administradoras sin
 * condominios, una fila sola). Lo de la administradora se repite en cada fila de sus condominios, así
 * que esas columnas no llevan total.
 *
 * @phpstan-type Overview array{today: string, organizations: list<array{id: int, name: string, status: string, plan: string|null, units: int, max_units: int|null, balance: int, overdue: int, overdue_days: int|null, bucket: string|null, condominiums: list<array{id: int, name: string, units: int, last_usage: array{month: string, amount: int}|null, residents: array{overdue: int, units_overdue: int, issued: int, collected: int}|null}>}>}
 */
final readonly class PlatformOverviewExport implements Exportable
{
    /**
     * @param  Overview  $overview
     */
    public function __construct(private array $overview) {}

    public function exportTitle(): string
    {
        return __('Tablero de la plataforma');
    }

    public function exportFilters(): array
    {
        return [__('Al :date', ['date' => CarbonImmutable::parse($this->overview['today'])->format('d/m/Y')])];
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Administradora')),
            new ExportColumn(__('Estado')),
            new ExportColumn(__('Plan')),
            ExportColumn::money(__('Debe a la plataforma'), total: false),
            ExportColumn::money(__('Vencido'), total: false),
            new ExportColumn(__('Días de atraso'), ColumnType::Integer),
            new ExportColumn(__('Condominio')),
            new ExportColumn(__('Viviendas'), ColumnType::Integer, total: true),
            new ExportColumn(__('Último uso facturado')),
            ExportColumn::money(__('Monto del uso')),
            ExportColumn::money(__('Deuda vencida de residentes')),
            new ExportColumn(__('Viviendas en mora'), ColumnType::Integer, total: true),
            new ExportColumn(__('Cobrado del mes (%)'), ColumnType::Integer),
        ];
    }

    public function exportCount(): int
    {
        return array_sum(array_map(fn (array $row): int => max(1, count($row['condominiums'])), $this->overview['organizations']));
    }

    public function exportRows(): iterable
    {
        foreach ($this->overview['organizations'] as $organization) {
            $head = [
                $organization['name'],
                OrganizationStatus::from($organization['status'])->label(),
                $organization['plan'],
                max(0, $organization['balance']),
                $organization['overdue'],
                $organization['overdue_days'],
            ];

            if ($organization['condominiums'] === []) {
                yield [...$head, null, null, null, null, null, null, null];

                continue;
            }

            foreach ($organization['condominiums'] as $condominium) {
                $residents = $condominium['residents'];

                yield [
                    ...$head,
                    $condominium['name'],
                    $condominium['units'],
                    $condominium['last_usage'] === null ? null : CarbonImmutable::parse($condominium['last_usage']['month'].'-01')->format('m/Y'),
                    $condominium['last_usage']['amount'] ?? null,
                    $residents['overdue'] ?? null,
                    $residents['units_overdue'] ?? null,
                    $residents === null || $residents['issued'] === 0 ? null : intdiv($residents['collected'] * 100, $residents['issued']),
                ];
            }
        }
    }
}
