<?php

declare(strict_types=1);

namespace App\Modules\Community\Console;

use App\Modules\Community\Actions\ProcessPolls;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Console\Command;

/**
 * VT1 (COM-03): cierra las votaciones vencidas y manda el recordatorio del día antes, en cada
 * condominio.
 */
final class ProcessPollsCommand extends Command
{
    protected $signature = 'votaciones:procesar';

    protected $description = 'Cierra las votaciones que llegaron al cierre y recuerda a los que faltan votar';

    public function handle(RunForEachCondominium $forEach, ProcessPolls $process): int
    {
        $closed = 0;
        $reminded = 0;
        $forEach->handle(function () use ($process, &$closed, &$reminded): void {
            $done = $process->handle();
            $closed += $done['closed'];
            $reminded += $done['reminded'];
        });

        $this->components->info(__('Cerradas: :closed. Recordatorios: :reminded.', ['closed' => $closed, 'reminded' => $reminded]));

        return self::SUCCESS;
    }
}
