<?php

declare(strict_types=1);

namespace App\Modules\Staff\Console;

use App\Modules\Staff\Actions\NotifyUncoveredShifts;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Console\Command;

/**
 * PE4 (PER-09): revisa cada condominio y avisa de los turnos de hoy que quedaron sin cubrir. Correrlo
 * de nuevo no repite avisos.
 */
final class NotifyUncoveredShiftsCommand extends Command
{
    protected $signature = 'personal:avisar-turnos';

    protected $description = 'Avisa de los turnos del personal que quedaron sin cubrir hoy en cada condominio';

    public function handle(RunForEachCondominium $forEach, NotifyUncoveredShifts $notify): int
    {
        $count = 0;

        $forEach->handle(function () use ($notify, &$count): void {
            $count += $notify->handle();
        });

        $this->components->info(__('Turnos avisados: :count', ['count' => $count]));

        return self::SUCCESS;
    }
}
