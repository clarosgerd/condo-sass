<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Dashboard\Indicator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * RE4: en el panel, lo que espera a cada uno de las rendiciones.
 *
 * - Directorio: las cerradas que esperan su aprobación.
 * - Administración: las observadas, y la del mes pasado si todavía no se cerró (solo si el
 *   condominio ya usa rendiciones).
 *
 * @internal
 */
final class MonthlyReportIndicators
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /** @return list<Indicator> */
    public function handle(): array
    {
        $indicators = [];
        $list = route('condominium.billing.monthly-reports.index');

        if (Gate::allows('billing.approve')) {
            $waiting = MonthlyReport::query()->where('status', MonthlyReportStatus::Closed)->count();

            if ($waiting > 0) {
                $indicators[] = new Indicator('monthly_reports_to_approve', 'pending', __('Rendiciones para aprobar'), $waiting, 'count', null, $list, 'warning', order: 96);
            }
        }

        if (Gate::allows('create', MonthlyReport::class) && MonthlyReport::query()->exists()) {
            $last = CarbonImmutable::parse(CarbonImmutable::now($this->condominium->handle()['timezone'])->toDateString())->startOfMonth()->subMonth();
            $observed = MonthlyReport::query()->where('status', MonthlyReportStatus::Observed)->count();
            $lastClosed = MonthlyReport::query()->where('period', $last->toDateString())->whereIn('status', [MonthlyReportStatus::Closed, MonthlyReportStatus::Approved])->exists();
            $pending = $observed + ($lastClosed ? 0 : 1);

            $indicators[] = new Indicator('monthly_reports_to_close', 'pending', __('Rendiciones por cerrar'), $pending, 'count',
                $observed > 0 ? trans_choice('{1} 1 observada por el directorio|[2,*] :count observadas por el directorio', $observed) : null,
                $list, $pending > 0 ? 'warning' : 'good', order: 97);
        }

        return $indicators;
    }
}
