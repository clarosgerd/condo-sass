<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Console;

use App\Modules\Tasks\Actions\GenerateRecurringTasks;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Console\Command;

/**
 * RC2 (TAR-12): crea, en cada condominio, las tareas de las recurrentes que tocan. Correrlo de nuevo
 * no repite tareas.
 */
final class GenerateRecurringTasksCommand extends Command
{
    protected $signature = 'tareas:generar-recurrentes';

    protected $description = 'Crea las tareas de las tareas recurrentes de cada condominio';

    public function handle(RunForEachCondominium $forEach, GenerateRecurringTasks $generate): int
    {
        $count = 0;

        $forEach->handle(function () use ($generate, &$count): void {
            $count += $generate->handle();
        });

        $this->components->info(__('Tareas creadas: :count', ['count' => $count]));

        return self::SUCCESS;
    }
}
