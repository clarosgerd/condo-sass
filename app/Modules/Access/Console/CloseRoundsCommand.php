<?php

declare(strict_types=1);

namespace App\Modules\Access\Console;

use App\Modules\Access\Actions\CloseRounds;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Console\Command;

/**
 * RD1 (ACC-17): cierra las vueltas de ronda que terminaron y avisa las que no se hicieron.
 */
final class CloseRoundsCommand extends Command
{
    protected $signature = 'porteria:cerrar-rondas';

    protected $description = 'Cierra las rondas que terminaron y avisa a la administración las que no se hicieron';

    public function handle(RunForEachCondominium $forEach, CloseRounds $close): int
    {
        $closed = 0;
        $missed = 0;
        $forEach->handle(function () use ($close, &$closed, &$missed): void {
            $result = $close->handle();
            $closed += $result['closed'];
            $missed += $result['missed'];
        });

        $this->components->info(__('Rondas cerradas: :closed. No hechas: :missed.', ['closed' => $closed, 'missed' => $missed]));

        return self::SUCCESS;
    }
}
