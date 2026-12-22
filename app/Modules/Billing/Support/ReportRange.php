<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * @internal RE3: el rango de fechas de un reporte (`from` y `to`, AAAA-MM-DD). Sin fechas válidas,
 * el mes en curso del condominio; si vienen al revés, se dan vuelta.
 */
final readonly class ReportRange
{
    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to) {}

    public static function fromRequest(Request $request): self
    {
        $month = app(DescribeActiveCondominium::class)->handle()['current_month'];
        $from = self::date($request->query('from')) ?? $month->startOfMonth();
        $to = self::date($request->query('to')) ?? $month->endOfMonth()->startOfDay();

        return $from->greaterThan($to) ? new self($to, $from) : new self($from, $to);
    }

    /** @return array{0: string, 1: string} */
    public function bounds(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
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
