<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Support\MonthlyReportBuilder;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RE4 (REP-06): cierra la rendición del mes: sus números quedan fijos y espera la aprobación del
 * directorio. Desde ahí el mes no admite egresos nuevos ni anulaciones.
 */
final class CloseMonthlyReport
{
    public function __construct(
        private readonly MonthlyReportBuilder $builder,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    public function handle(CarbonImmutable $month, ?int $closedBy = null): MonthlyReport
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();
        $blockers = MonthlyReports::closingBlockers($month, $today);

        if ($blockers !== []) {
            throw ValidationException::withMessages(['report' => $blockers[0]]);
        }

        return DB::transaction(function () use ($month, $closedBy): MonthlyReport {
            $report = MonthlyReports::for($month);
            $report = $report === null
                ? MonthlyReport::query()->create(['period' => $month->startOfMonth()->toDateString(), 'status' => MonthlyReportStatus::Draft])
                : MonthlyReport::query()->lockForUpdate()->findOrFail($report->id);

            if (! $report->status->isEditable()) {
                throw ValidationException::withMessages(['report' => __('La rendición ya está cerrada.')]);
            }

            if (MonthlyReports::isFirst($month) && $report->opening_balance === null) {
                $report->opening_balance = 0;
            }

            $report->forceFill([
                'snapshot' => $this->builder->build($report),
                'status' => MonthlyReportStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $closedBy,
                'observation' => null,
            ])->save();

            return $report;
        });
    }
}
