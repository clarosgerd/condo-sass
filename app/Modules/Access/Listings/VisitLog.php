<?php

declare(strict_types=1);

namespace App\Modules\Access\Listings;

use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * M1 (ACC-06): la bitácora de portería para la administración. Filtra por rango de fechas de
 * entrada (días del condominio; por defecto, los últimos 3), vivienda, tipo, placa, punto de acceso
 * si sigue adentro o salió y si entró con invitación (O3); busca por CI, nombre, placa u observaciones. La usan la pantalla y la
 * exportación, así el archivo sale con los mismos filtros.
 */
final class VisitLog implements Exportable
{
    /** Días que muestra sin filtro: hoy y los dos anteriores. */
    public const int DEFAULT_DAYS = 3;

    public readonly Listing $listing;

    public readonly string $from;

    public readonly string $to;

    public readonly ?int $unitId;

    public readonly ?VisitType $type;

    public readonly string $plate;

    public readonly ?int $pointId;

    /** 'inside', 'exited' o null (todas). */
    public readonly ?string $status;

    /** 'invited', 'direct' o null (todas). */
    public readonly ?string $origin;

    private readonly string $timezone;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'entered_at' => 'entered_at',
            'exited_at' => 'exited_at',
        ], defaultSort: 'entered_at', defaultDirection: 'desc');

        $this->timezone = app(DescribeActiveCondominium::class)->handle()['timezone'];
        $today = CarbonImmutable::now($this->timezone)->toDateString();
        $from = self::date($request->query('from')) ?? CarbonImmutable::parse($today)->subDays(self::DEFAULT_DAYS - 1)->toDateString();
        $to = self::date($request->query('to')) ?? $today;
        [$this->from, $this->to] = $from <= $to ? [$from, $to] : [$to, $from];

        $this->unitId = $request->integer('unit') ?: null;
        $this->type = VisitType::tryFrom((string) $request->query('type', ''));
        $this->plate = mb_substr(mb_strtoupper(preg_replace('/\s+/u', '', (string) $request->query('plate', '')) ?? ''), 0, 12);
        $this->pointId = $request->integer('point') ?: null;
        $status = (string) $request->query('status', '');
        $this->status = in_array($status, ['inside', 'exited'], true) ? $status : null;
        $origin = (string) $request->query('origin', '');
        $this->origin = in_array($origin, ['invited', 'direct'], true) ? $origin : null;
    }

    /**
     * @return Builder<Visit>
     */
    public function query(): Builder
    {
        // Los días son del condominio; la base compara en UTC.
        $since = CarbonImmutable::parse($this->from, $this->timezone)->startOfDay()->utc();
        $until = CarbonImmutable::parse($this->to, $this->timezone)->addDay()->startOfDay()->utc();

        $query = Visit::query()->with(['accessPoint:id,name', 'registrar:id,name'])
            ->where('entered_at', '>=', $since)->where('entered_at', '<', $until)
            ->when($this->unitId !== null, fn ($query) => $query->where('unit_id', $this->unitId))
            ->when($this->type !== null, fn ($query) => $query->where('type', $this->type))
            ->when($this->plate !== '', fn ($query) => $query->where('plate', 'like', '%'.addcslashes($this->plate, '\\%_').'%'))
            ->when($this->pointId !== null, fn ($query) => $query->where('access_point_id', $this->pointId))
            ->when($this->status === 'inside', fn ($query) => $query->whereNull('exited_at'))
            ->when($this->status === 'exited', fn ($query) => $query->whereNotNull('exited_at'))
            ->when($this->origin === 'invited', fn ($query) => $query->whereNotNull('visit_invitation_id'))
            ->when($this->origin === 'direct', fn ($query) => $query->whereNull('visit_invitation_id'));

        $this->listing->search($query, ['document', 'name', 'plate', 'notes']);
        $this->listing->sort($query)->orderByDesc('id');

        return $query;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [
            ...$this->listing->filters(),
            'from' => $this->from,
            'to' => $this->to,
            'unit' => $this->unitId,
            'type' => $this->type?->value,
            'plate' => $this->plate === '' ? null : $this->plate,
            'point' => $this->pointId,
            'status' => $this->status,
            'origin' => $this->origin,
        ];
    }

    public function exportTitle(): string
    {
        return __('Bitácora de portería');
    }

    public function exportFilters(): array
    {
        $date = fn (string $value) => CarbonImmutable::parse($value)->format('d/m/Y');
        $unit = $this->unitId === null ? null : (app(DescribeUnits::class)->handle([$this->unitId])[$this->unitId]['code'] ?? '#'.$this->unitId);
        $point = $this->pointId === null ? null : (AccessPoint::query()->whereKey($this->pointId)->value('name') ?? '#'.$this->pointId);

        $parts = [
            __('Del :from al :to', ['from' => $date($this->from), 'to' => $date($this->to)]),
            $unit !== null ? __('Vivienda: :unit', ['unit' => $unit]) : null,
            $this->type !== null ? __('Tipo: :type', ['type' => $this->type->label()]) : null,
            $this->plate !== '' ? __('Placa: :plate', ['plate' => $this->plate]) : null,
            $point !== null ? __('Punto: :point', ['point' => $point]) : null,
            match ($this->status) {
                'inside' => __('Solo adentro'),
                'exited' => __('Solo las que salieron'),
                default => null,
            },
            match ($this->origin) {
                'invited' => __('Solo con invitación'),
                'direct' => __('Solo sin invitación'),
                default => null,
            },
            $this->listing->search !== '' ? __('Búsqueda: «:q»', ['q' => $this->listing->search]) : null,
        ];

        return array_values(array_filter($parts, fn (mixed $part): bool => is_string($part) && $part !== ''));
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Entrada'), ColumnType::DateTime),
            new ExportColumn(__('Salida'), ColumnType::DateTime),
            new ExportColumn(__('CI')),
            new ExportColumn(__('Nombre')),
            new ExportColumn(__('Tipo')),
            new ExportColumn(__('Vivienda')),
            new ExportColumn(__('Placa')),
            new ExportColumn(__('Punto')),
            new ExportColumn(__('Observaciones')),
            new ExportColumn(__('Restringido')),
            new ExportColumn(__('Con invitación')),
            new ExportColumn(__('Registró')),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->lazy(500)->chunk(500) as $chunk) {
            $units = app(DescribeUnits::class)->handle(array_values(array_unique(array_filter($chunk->map(fn (Visit $visit) => $visit->unit_id)->all()))));

            foreach ($chunk as $visit) {
                yield [
                    $visit->entered_at,
                    $visit->exited_at,
                    $visit->document,
                    $visit->name,
                    $visit->type->label(),
                    $visit->unit_id === null ? null : ($units[$visit->unit_id]['code'] ?? '—'),
                    $visit->plate,
                    $visit->accessPoint->name,
                    $visit->notes,
                    $visit->restricted_person_id !== null ? (string) __('Sí') : null,
                    $visit->visit_invitation_id !== null ? (string) __('Sí') : null,
                    $visit->registrar?->name,
                ];
            }
        }
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof CarbonImmutable && $date->toDateString() === $value ? $value : null;
    }
}
