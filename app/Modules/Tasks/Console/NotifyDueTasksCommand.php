<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Console;

use App\Modules\Tasks\Actions\NotifyDueTasks;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Console\Command;

/**
 * T3: el aviso diario de las tareas por vencer. Correrlo de nuevo no repite avisos.
 */
final class NotifyDueTasksCommand extends Command
{
    protected $signature = 'tareas:avisar-vencimientos';

    protected $description = 'Avisa a quien corresponde de las tareas de cada condominio que vencen o vencieron';

    public function handle(RunForEachCondominium $forEach, NotifyDueTasks $notify): int
    {
        $count = 0;

        $forEach->handle(function () use ($notify, &$count): void {
            $count += $notify->handle();
        });

        $this->components->info(__('Tareas avisadas: :count', ['count' => $count]));

        return self::SUCCESS;
    }
}
