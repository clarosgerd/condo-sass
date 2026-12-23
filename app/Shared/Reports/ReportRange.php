<?php

declare(strict_types=1);

namespace App\Shared\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * RE3 (y RE5 en reservas, mantenimiento y portería): el rango de fechas de un reporte (`from` y `to`, AAAA-MM-DD). Sin fechas válidas,
 * el mes en curso del condominio (lo pasa quien lo llama); si vienen al revés, se dan vuelta.
 */
final readonly class ReportRange
{
    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to) {}

    /** `$month`: el mes en curso del condominio (su primer día), para cuando no vienen fechas. */
    public static function fromRequest(Request $request, CarbonImmutable $month): self
    {
        $from = self::date($request->query('from')) ?? $month->startOfMonth();
        $to = self::date($request->query('to')) ?? $month->endOfMonth()->startOfDay();

        return $from->greaterThan($to) ? new self($to, $from) : new self($from, $to);
    }

    /** @return array{0: string, 1: string} */
    public function bounds(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
    }

    /**
     * RE5: el rango como instantes, para columnas con hora: desde la medianoche del primer día hasta la
     * del día siguiente al último, en la zona del condominio.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function instants(string $timezone): array
    {
        return [
            CarbonImmutable::parse($this->from->toDateString(), $timezone)->utc(),
            CarbonImmutable::parse($this->to->toDateString(), $timezone)->addDay()->utc(),
        ];
    }

    /** @return array{from: string, to: string} */
    public function filters(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }

    public function label(): string
    {
        return __('Del :from al :to', ['from' => $this->from->format('d/m/Y'), 'to' => $this->to->format('d/m/Y')]);
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof CarbonImmutable && $date->toDateString() === $value ? $date : null;
    }
}
