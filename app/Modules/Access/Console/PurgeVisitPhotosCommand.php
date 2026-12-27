<?php

declare(strict_types=1);

namespace App\Modules\Access\Console;

use App\Modules\Access\Actions\PurgeVisitPhotos;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Console\Command;

/**
 * FV1 (ACC-16): cada día, borra las fotos de visitas que pasaron el plazo de su condominio.
 */
final class PurgeVisitPhotosCommand extends Command
{
    protected $signature = 'porteria:borrar-fotos';

    protected $description = 'Borra las fotos de visitas que pasaron el plazo de cada condominio';

    public function handle(RunForEachCondominium $forEach, PurgeVisitPhotos $purge): int
    {
        $deleted = 0;
        $forEach->handle(function () use ($purge, &$deleted): void {
            $deleted += $purge->handle();
        });

        $this->components->info(__('Fotos borradas: :count.', ['count' => $deleted]));

        return self::SUCCESS;
    }
}
