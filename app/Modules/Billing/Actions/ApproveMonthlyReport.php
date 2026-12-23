<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Support\MonthlyReportPdf;
use App\Modules\Community\Actions\PublishAnnouncement;
use App\Modules\Community\Actions\SaveAnnouncement;
use App\Modules\Community\Actions\SaveDocument;
use App\Modules\Community\Enums\AnnouncementAudience;
use App\Modules\Community\Enums\DocumentCategory;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * RE4 (REP-07): el directorio aprueba la rendición cerrada. La versión para residentes (solo totales)
 * queda en Documentos, como financiera, y un comunicado avisa a todo el condominio. Ya no cambia.
 */
final class ApproveMonthlyReport
{
    /** Quiénes ven el documento (la administración ve todos). */
    public const array DOCUMENT_ROLES = [CondominiumRole::Owner, CondominiumRole::Tenant, CondominiumRole::Board, CondominiumRole::Accountant];

    public function __construct(
        private readonly SaveDocument $documents,
        private readonly SaveAnnouncement $announcements,
        private readonly PublishAnnouncement $publish,
    ) {}

    public function handle(MonthlyReport $report, ?int $approvedBy = null): MonthlyReport
    {
        $path = tempnam(sys_get_temp_dir(), 'rendicion');

        try {
            $report = DB::transaction(function () use ($report, $approvedBy, $path): MonthlyReport {
                $report = MonthlyReport::query()->lockForUpdate()->findOrFail($report->id);

                if ($report->status !== MonthlyReportStatus::Closed || $report->snapshot === null) {
                    throw ValidationException::withMessages(['report' => __('Solo se aprueba una rendición que espera aprobación.')]);
                }

                $report->forceFill(['status' => MonthlyReportStatus::Approved, 'approved_at' => now(), 'approved_by' => $approvedBy]);
                file_put_contents((string) $path, MonthlyReportPdf::render($report, residents: true)->output());

                $document = $this->documents->handle(null, [
                    'title' => $this->title($report),
                    'category' => DocumentCategory::Financial,
                    'roles' => array_map(fn (CondominiumRole $role) => $role->value, self::DOCUMENT_ROLES),
                ], ['file' => new SplFileInfo((string) $path), 'name' => 'rendicion-'.$report->key().'.pdf'], $approvedBy);

                $report->forceFill(['document_id' => $document->id])->save();

                return $report;
            });
        } finally {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }
        }

        $announcement = $this->announcements->handle(null, [
            'title' => $this->title($report),
            'body' => __('Ya está la rendición de cuentas de :month, aprobada por el directorio. La encontrás en Documentos.', [
                'month' => $report->period->translatedFormat('F \d\e Y'),
            ]),
            'audience' => AnnouncementAudience::All,
            'audience_value' => null,
        ], $approvedBy);
        $this->publish->handle($announcement);

        return $report;
    }

    private function title(MonthlyReport $report): string
    {
        return __('Rendición de cuentas de :month', ['month' => $report->period->translatedFormat('F \d\e Y')]);
    }
}
