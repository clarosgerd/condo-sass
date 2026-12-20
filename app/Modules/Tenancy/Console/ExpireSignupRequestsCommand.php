<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Actions\ExpireSignupRequests;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use Illuminate\Console\Command;

/**
 * X4: vence las solicitudes de registro que no pagaron el primer mes a tiempo. Se puede repetir.
 */
final class ExpireSignupRequestsCommand extends Command
{
    protected $signature = 'plataforma:vencer-solicitudes';

    protected $description = 'Rechaza las solicitudes de registro que vencieron sin pago';

    public function handle(ExpireSignupRequests $expire): int
    {
        $expired = $expire->handle(SubscriptionAccount::today());

        $this->components->info(trans_choice('{0} Ninguna solicitud venció.|{1} Venció una solicitud: :names|[2,*] Vencieron :count solicitudes: :names', count($expired), [
            'count' => count($expired),
            'names' => implode(', ', $expired),
        ]));

        return self::SUCCESS;
    }
}
