<?php

declare(strict_types=1);

namespace App\Modules\Payments\Console;

use App\Modules\Payments\Actions\CheckIntents;
use Illuminate\Console\Command;

/**
 * V3: la consulta periódica de los cobros por QR. Correrla de nuevo no registra nada dos veces.
 */
final class CheckIntentsCommand extends Command
{
    protected $signature = 'cobros:consultar';

    protected $description = 'Consulta los cobros por QR pendientes, registra los pagados y cierra los vencidos';

    public function handle(CheckIntents $check): int
    {
        $result = $check->handle();
        $this->components->info(__('Cobros consultados: :count. Con error: :failed', ['count' => $result['checked'], 'failed' => $result['failed']]));

        return self::SUCCESS;
    }
}
