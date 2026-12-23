<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Budget;
use App\Modules\Billing\Support\BudgetPdf;
use App\Modules\Community\Actions\PublishAnnouncement;
use App\Modules\Community\Actions\SaveAnnouncement;
use App\Modules\Community\Actions\SaveDocument;
use App\Modules\Community\Enums\AnnouncementAudience;
use App\Modules\Community\Enums\DocumentCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * PR2 (PRE-05): el directorio publica el presupuesto aprobado para los residentes, como la rendición:
 * un PDF con los totales por cuenta en Documentos (financiera) y un comunicado a todo el condominio.
 * Sin las notas, que son para el directorio. Una vez por versión.
 */
final class PublishBudget
{
    public function __construct(
        private readonly SaveDocument $documents,
        private readonly SaveAnnouncement $announcements,
        private readonly PublishAnnouncement $publish,
    ) {}

    public function handle(Budget $budget, ?int $publishedBy = null): Budget
    {
        $path = tempnam(sys_get_temp_dir(), 'presupuesto');

        try {
            $budget = DB::transaction(function () use ($budget, $publishedBy, $path): Budget {
                $budget = Budget::query()->lockForUpdate()->findOrFail($budget->id);

                if ($budget->status !== BudgetStatus::Approved || $budget->published_at !== null) {
                    throw ValidationException::withMessages(['budget' => __('Solo se publica un presupuesto aprobado, una vez.')]);
                }

                file_put_contents((string) $path, BudgetPdf::render($budget)->output());

                $document = $this->documents->handle(null, [
                    'title' => $this->title($budget),
                    'category' => DocumentCategory::Financial,
                    'roles' => array_map(fn ($role) => $role->value, ApproveMonthlyReport::DOCUMENT_ROLES),
                ], ['file' => new SplFileInfo((string) $path), 'name' => 'presupuesto-'.$budget->year.'-v'.$budget->version.'.pdf'], $publishedBy);

                $budget->forceFill(['document_id' => $document->id, 'published_at' => now(), 'published_by' => $publishedBy])->save();

                return $budget;
            });
        } finally {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }
        }

        $announcement = $this->announcements->handle(null, [
            'title' => $this->title($budget),
            'body' => $budget->version > 1
                ? __('El directorio aprobó una nueva versión del presupuesto de :year. La encontrás en Documentos.', ['year' => $budget->year])
                : __('Ya está el presupuesto de :year, aprobado por el directorio. Lo encontrás en Documentos.', ['year' => $budget->year]),
            'audience' => AnnouncementAudience::All,
            'audience_value' => null,
        ], $publishedBy);
        $this->publish->handle($announcement);

        return $budget;
    }

    private function title(Budget $budget): string
    {
        return $budget->version > 1
            ? __('Presupuesto :year (versión :version)', ['year' => $budget->year, 'version' => $budget->version])
            : __('Presupuesto :year', ['year' => $budget->year]);
    }
}
