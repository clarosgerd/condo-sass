<?php

declare(strict_types=1);

namespace App\Modules\Exports\Jobs;

use App\Modules\Exports\Actions\WriteExport;
use App\Modules\Exports\Enums\ExportStatus;
use App\Modules\Exports\Models\Export;
use App\Modules\Exports\Notifications\ExportReady;
use App\Modules\Exports\Support\ExportFiles;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\ExportRegistry;
use App\Shared\Jobs\TenantAwareJob;
use Throwable;

/**
 * J1: arma en la cola una exportación grande y le avisa por correo a quien la pidió. Corre dentro
 * del condominio (TenantAwareJob); recibe el id, no el modelo.
 */
final class GenerateExport extends TenantAwareJob
{
    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $exportId) {}

    public function handle(ExportRegistry $registry, WriteExport $write, DescribeActiveCondominium $condominium): void
    {
        $export = Export::query()->find($this->exportId);

        if ($export === null || $export->status !== ExportStatus::Pending) {
            return;
        }

        $path = ExportFiles::path($export->condominium_id, $export->format);

        try {
            $rows = $write->handle($registry->make($export->type, $export->params), $export->format, ExportFiles::absolute($path));
        } catch (Throwable $exception) {
            ExportFiles::delete($path);
            $export->forceFill(['status' => ExportStatus::Failed, 'error' => mb_substr($exception->getMessage(), 0, 500), 'finished_at' => now()])->save();

            throw $exception;
        }

        $export->forceFill([
            'status' => ExportStatus::Done,
            'rows' => $rows,
            'file_path' => $path,
            'file_name' => ExportFiles::name($export->title, $export->format),
            'finished_at' => now(),
        ])->save();

        $export->user->notify(new ExportReady($export, $condominium->handle()['name']));
    }
}
