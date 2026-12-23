<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Models\MonthlyReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RE4: el directorio devuelve la rendición cerrada con un motivo. Vuelve a la administración, que la
 * corrige (el mes se abre otra vez) y la cierra de nuevo.
 */
final class ObserveMonthlyReport
{
    public function handle(MonthlyReport $report, string $reason, ?int $observedBy = null): MonthlyReport
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Contá qué hay que revisar.')]);
        }

        return DB::transaction(function () use ($report, $reason, $observedBy): MonthlyReport {
            $report = MonthlyReport::query()->lockForUpdate()->findOrFail($report->id);

            if ($report->status !== MonthlyReportStatus::Closed) {
                throw ValidationException::withMessages(['reason' => __('Solo se observa una rendición que espera aprobación.')]);
            }

            $report->forceFill([
                'status' => MonthlyReportStatus::Observed,
                'snapshot' => null,
                'closed_at' => null,
                'observation' => $reason,
                'observed_at' => now(),
                'observed_by' => $observedBy,
            ])->save();

            return $report;
        });
    }
}
