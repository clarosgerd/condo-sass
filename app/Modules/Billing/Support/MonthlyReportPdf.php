<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Money\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use Carbon\CarbonImmutable;

/**
 * @internal RE4: la rendición en PDF (A4). La completa, para la administración y el directorio, o la
 * de residentes (solo totales). Sin cerrar, sale con los números en vivo y marcada como borrador.
 */
final class MonthlyReportPdf
{
    public static function render(MonthlyReport $report, bool $residents = false): Document
    {
        return Pdf::setOption(['isFontSubsettingEnabled' => true, 'tempDir' => storage_path('framework')])
            ->loadView('billing::reports.monthly', self::viewData($report, $residents))
            ->setPaper('a4');
    }

    /**
     * Lo que recibe la vista: los números fijos de la rendición (o en vivo, si es un borrador) y,
     * para los residentes, solo los totales.
     *
     * @return array<string, mixed>
     */
    public static function viewData(MonthlyReport $report, bool $residents = false): array
    {
        $place = app(DescribeActiveCondominium::class)->handle();
        $snapshot = $report->snapshot ?? app(MonthlyReportBuilder::class)->build($report);
        $data = $residents ? MonthlyReportBuilder::forResidents($snapshot) : $snapshot;
        $money = fn (mixed $amount): string => Money::format((int) $amount, $place['currency']);
        $date = fn (mixed $day): string => CarbonImmutable::parse((string) $day)->format('d/m/Y');

        return [
            'condominium' => ['name' => $place['name'], 'address' => $place['address']],
            'month' => $report->period->translatedFormat('F \d\e Y'),
            'residents' => $residents,
            'draft' => ! $report->status->isLocked(),
            'approved' => $report->status === MonthlyReportStatus::Approved ? $report->approved_at?->setTimezone($place['timezone'])->format('d/m/Y') : null,
            'data' => $data,
            'money' => $money,
            'date' => $date,
        ];
    }
}
