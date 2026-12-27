<?php

declare(strict_types=1);

namespace App\Modules\Community\Console;

use App\Modules\Community\Actions\ProcessMeetings;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Console\Command;

/**
 * MT1 (COM-04): manda el recordatorio del día antes de cada reunión convocada, en cada condominio.
 */
final class ProcessMeetingsCommand extends Command
{
    protected $signature = 'reuniones:procesar';

    protected $description = 'Recuerda a los convocados las reuniones del día siguiente';

    public function handle(RunForEachCondominium $forEach, ProcessMeetings $process): int
    {
        $reminded = 0;
        $forEach->handle(function () use ($process, &$reminded): void {
            $reminded += $process->handle();
        });

        $this->components->info(__('Recordatorios: :reminded.', ['reminded' => $reminded]));

        return self::SUCCESS;
    }
}
