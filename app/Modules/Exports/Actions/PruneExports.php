<?php

declare(strict_types=1);

namespace App\Modules\Exports\Actions;

use App\Modules\Exports\Models\Export;
use App\Modules\Exports\Support\ExportFiles;

/**
 * J1: borra las exportaciones del condominio activo con más de Export::KEEP_DAYS días, con sus
 * archivos. Devuelve cuántas borró.
 */
final class PruneExports
{
    public function handle(): int
    {
        $count = 0;

        Export::query()->where('created_at', '<', now()->subDays(Export::KEEP_DAYS))
            ->each(function (Export $export) use (&$count): void {
                ExportFiles::delete($export->file_path);
                $export->delete();
                $count++;
            });

        return $count;
    }
}
