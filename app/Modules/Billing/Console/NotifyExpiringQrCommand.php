<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Actions\NotifyExpiringQr;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Console\Command;

/**
 * Bloque U: el aviso diario de los QR de cobro por vencer. Correrlo de nuevo no repite avisos.
 */
final class NotifyExpiringQrCommand extends Command
{
    protected $signature = 'cobranza:avisar-qr';

    protected $description = 'Avisa a la administración de cada condominio que su QR de cobro está por vencer';

    public function handle(RunForEachCondominium $forEach, NotifyExpiringQr $notify): int
    {
        $sent = 0;

        $forEach->handle(function () use ($notify, &$sent): void {
            $sent += $notify->handle() ? 1 : 0;
        });

        $this->components->info(__('Condominios avisados: :count', ['count' => $sent]));

        return self::SUCCESS;
    }
}
