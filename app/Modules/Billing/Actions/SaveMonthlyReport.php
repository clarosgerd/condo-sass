<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Support\MonthlyReports;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * RE4: guarda lo que la administración agrega a la rendición mientras la arma: las notas y, en la
 * primera, el saldo inicial. Crea el borrador si todavía no existe.
 */
final class SaveMonthlyReport
{
    /**
     * @param  array{notes: string|null, opening_balance?: int|null}  $data
     */
    public function handle(CarbonImmutable $month, array $data): MonthlyReport
    {
        $report = MonthlyReports::for($month) ?? new MonthlyReport([
            'period' => $month->startOfMonth()->toDateString(),
            'status' => MonthlyReportStatus::Draft,
        ]);

        if (! $report->status->isEditable()) {
            throw ValidationException::withMessages(['notes' => __('La rendición ya está cerrada.')]);
        }

        $report->notes = $data['notes'];

        if (MonthlyReports::isFirst($month)) {
            $report->opening_balance = $data['opening_balance'] ?? 0;
        }

        $report->save();

        return $report;
    }
}
