<?php

declare(strict_types=1);

namespace App\Modules\Exports\Console;

use App\Modules\Exports\Actions\PruneExports;
use App\Modules\Exports\Models\Export;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Condominium;
use Illuminate\Console\Command;

/**
 * J1: borra las exportaciones viejas de cada condominio. Lo corre el scheduler cada noche.
 */
final class PruneExportsCommand extends Command
{
    protected $signature = 'exportaciones:limpiar';

    protected $description = 'Borra las exportaciones (y sus archivos) con más de '.Export::KEEP_DAYS.' días';

    public function handle(RunForEachCondominium $forEach, PruneExports $prune): int
    {
        $total = 0;
        $forEach->handle(function (Condominium $condominium) use ($prune, &$total): void {
            $total += $prune->handle();
        });

        $this->components->info(trans_choice(':count exportación borrada.|:count exportaciones borradas.', $total, ['count' => $total]));

        return self::SUCCESS;
    }
}
